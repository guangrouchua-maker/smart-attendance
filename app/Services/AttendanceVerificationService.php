<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CheckinRejection;
use App\Models\ClassSession;
use App\Models\QrToken;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/** Attendance Verification Module. */
class AttendanceVerificationService
{
    public function __construct(private BehaviourAnalysisService $behaviour)
    {
    }

    // ---- Scan tickets ----------------------------------------------------------
    // When a QR code is scanned the server records the exact scan time in an encrypted "ticket".

    public function issueScanTicket(User $student, string $token): string
    {
        return Crypt::encryptString(json_encode([
            'token' => $token,
            'student' => $student->id,
            'scanned_at' => now()->getTimestampMs(),
        ]));
    }

    /**
     * @param  array{ip:string, browser_device_token:string, user_agent:?string}  $client
     * @return array{accepted:bool, reason?:string, message?:string, record?:AttendanceRecord, session?:ClassSession}
     */
    public function verify(User $student, string $ticket, ?float $lat, ?float $lng, ?float $accuracy, array $client): array
    {
        $context = [
            'student' => $student,
            'client' => $client,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => $accuracy,
            'session' => null,
            'token' => null,
            'distance' => null,
            'tolerance' => 0,
        ];

        // Read the scan ticket (tampered or someone else's ticket = invalid QR)
        try {
            $data = json_decode(Crypt::decryptString($ticket), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return $this->reject($context, CheckinRejection::QR_INVALID);
        }

        if ((int) ($data['student'] ?? 0) !== (int) $student->id) {
            return $this->reject($context, CheckinRejection::QR_INVALID);
        }

        $scannedAt = Carbon::createFromTimestampMs($data['scanned_at'])->setTimezone(config('app.timezone'));
        $token = QrToken::with('classSession.classGroup.course')->where('token', $data['token'] ?? '')->first();
        $session = $token?->classSession;
        $context['token'] = $token;
        $context['session'] = $session;

        // 1. Location permission
        if ($lat === null || $lng === null) {
            return $this->reject($context, CheckinRejection::LOCATION_DENIED);
        }

        // 2. QR code valid
        if (! $token) {
            return $this->reject($context, CheckinRejection::QR_INVALID);
        }
        $session->closeIfExpired();
        if (! $session->isOpen()) {
            return $this->reject($context, CheckinRejection::SESSION_INACTIVE, 'Session status: ' . $session->status);
        }
        if ($scannedAt->gt($token->expires_at)) {
            return $this->reject($context, CheckinRejection::QR_EXPIRED, 'QR code had already expired when scanned');
        }
        if ($scannedAt->diffInSeconds(now()) > config('attendance.scan_ticket_seconds')) {
            return $this->reject($context, CheckinRejection::QR_EXPIRED, 'Check-in submitted too long after scanning');
        }

        // 3. Enrolled in this class group
        if (! $session->classGroup->students()->whereKey($student->id)->exists()) {
            return $this->reject($context, CheckinRejection::NOT_ENROLLED);
        }

        // 4. Session active
        $session->closeIfExpired();
        if (! $session->isOpen()) {
            return $this->reject($context, CheckinRejection::SESSION_INACTIVE);
        }

        // 5. Within permitted area — allowing for the reported GPS accuracy (capped)
        $distance = $this->distanceInMetres($lat, $lng, $session->venue_latitude, $session->venue_longitude);
        $context['distance'] = $distance;
        $tolerance = min(max($accuracy ?? 0, 0), config('attendance.location.accuracy_tolerance_max'));
        $context['tolerance'] = $tolerance;
        if ($distance - $tolerance > $session->allowed_radius_m) {
            return $this->reject($context, CheckinRejection::OUTSIDE_RADIUS, sprintf(
                'Distance %d m (accuracy ±%d m, tolerance %d m), limit %d m',
                round($distance), round($accuracy ?? 0), round($tolerance), $session->allowed_radius_m
            ));
        }

        // 6. Duplicate
        if ($session->attendanceRecords()->where('student_id', $student->id)->exists()) {
            return $this->reject($context, CheckinRejection::DUPLICATE);
        }

        // All checks passed -> record attendance
        try {
            $record = $session->attendanceRecords()->create([
                'student_id' => $student->id,
                'qr_token_id' => $token->id,
                'scanned_at' => $scannedAt,
                // Seconds between this QR code being issued and the scan — evidence only
                'submission_delay_s' => round(max(0, $token->created_at->diffInMilliseconds($scannedAt, false)) / 1000, 2),
                'ip_address' => $client['ip'],
                'browser_device_token' => $client['browser_device_token'],
                'user_agent' => $client['user_agent'],
                'latitude' => $lat,
                'longitude' => $lng,
                'location_accuracy_m' => $accuracy,
                'distance_m' => round($distance, 2),
                'status' => 'present',
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two submissions at the same instant — the database unique index caught it
            return $this->reject($context, CheckinRejection::DUPLICATE);
        }

        // -> Behaviour Analysis Module
        $this->behaviour->analyse($record);

        return ['accepted' => true, 'record' => $record, 'session' => $session];
    }

    /** Logs the rejection and returns the message shown to the student. */
    private function reject(array $c, string $reason, ?string $details = null): array
    {
        CheckinRejection::create([
            'student_id' => $c['student']->id,
            'class_session_id' => $c['session']?->id,
            'qr_token_id' => $c['token']?->id,
            'reason' => $reason,
            'details' => $details,
            'ip_address' => $c['client']['ip'],
            'browser_device_token' => $c['client']['browser_device_token'],
            'latitude' => $c['lat'],
            'longitude' => $c['lng'],
            'location_accuracy_m' => $c['accuracy'],
            'distance_m' => $c['distance'] !== null ? round($c['distance'], 2) : null,
            'attempted_at' => now(),
        ]);

        return [
            'accepted' => false,
            'reason' => $reason,
            'message' => $this->studentMessage($reason, $c),
        ];
    }

    private function studentMessage(string $reason, array $c): string
    {
        $session = $c['session'];
        $class = $session ? $session->classGroup->course->code . ' ' . $session->classGroup->group_code : 'this class';

        return match ($reason) {
            CheckinRejection::LOCATION_DENIED => 'Location access is required to check in. Please allow location access and try again.',
            CheckinRejection::QR_INVALID => "This QR code isn't valid for any attendance session. Scan the code your lecturer is displaying.",
            CheckinRejection::QR_EXPIRED => 'This QR code has expired. Scan the code currently shown by your lecturer and complete the check-in straight away.',
            CheckinRejection::NOT_ENROLLED => "You are not registered in {$class}, so you can't check in to this session.",
            CheckinRejection::SESSION_INACTIVE => "The attendance session for {$class} is not open.",
            CheckinRejection::OUTSIDE_RADIUS => sprintf(
                'You appear to be about %d m from %s (your location accuracy: ±%d m). You must be within %d m of the venue to check in. If you are at the venue, move nearer to a window or turn on precise location, then scan again.',
                round($c['distance']), $session->venue, round($c['accuracy'] ?? 0), $session->allowed_radius_m
            ),
            CheckinRejection::DUPLICATE => "You have already checked in to this session for {$class}.",
            default => 'Your check-in could not be recorded.',
        };
    }

    /** Great-circle (Haversine) distance between two GPS points, in metres. */
    public function distanceInMetres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
