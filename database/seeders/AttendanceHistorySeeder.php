<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceHistorySeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(2026); // same history every time you reseed

        $studentRate = [];   // student id => personal attendance probability
        $proxyCase = 0;

        $sessions = ClassSession::with(['classGroup.students:id', 'classGroup.lecturer'])
            ->where('status', 'closed')
            ->orderBy('starts_at')
            ->get();

        foreach ($sessions as $session) {
            $rows = [];
            $rejections = [];
            $now = now();

            foreach ($session->classGroup->students as $student) {
                $rate = $studentRate[$student->id] ??= mt_rand(60, 98) / 100;

                if (mt_rand(1, 1000) / 1000 > $rate) {
                    // Absent — sometimes with a rejected attempt from far away
                    if (mt_rand(1, 100) <= 6) {
                        $rejections[] = $this->rejection($session, $student->id, $now);
                    }
                    continue;
                }

                $scannedAt = mt_rand(1, 100) <= 6
                    ? $session->ends_at->copy()->subSeconds(mt_rand(60, 540))            // near the end of class
                    : $session->starts_at->copy()->addSeconds(mt_rand(20, 15 * 60));    // first 15 minutes

                [$lat, $lng, $distance] = $this->pointNear($session, mt_rand(3, 60));

                $rows[] = [
                    'class_session_id' => $session->id,
                    'student_id' => $student->id,
                    'qr_token_id' => null,
                    'scanned_at' => $scannedAt,
                    'submission_delay_s' => mt_rand(50, 2800) / 100,   // 0.5–28 s into a 30 s QR code
                    'ip_address' => '10.20.' . mt_rand(0, 40) . '.' . mt_rand(2, 254),
                    'browser_device_token' => hash('sha256', 'seed-device-' . $student->id),
                    'user_agent' => 'Seeded demo data',
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_accuracy_m' => mt_rand(5, 30),
                    'distance_m' => $distance,
                    'risk_score' => 0,
                    'status' => 'present',
                    'analysed_at' => $scannedAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                AttendanceRecord::insert($chunk);
            }
            if ($rejections) {
                DB::table('checkin_rejections')->insert($rejections);
            }

            // Proxy-attendance example in some lecture sessions
            if ($session->classGroup->type === 'lecture' && mt_rand(1, 100) <= 60) {
                $this->addProxyCase($session, $proxyCase++);
            }
        }
    }

    /** Two students checked in from the same phone; already reviewed (or auto-resolved). */
    private function addProxyCase(ClassSession $session, int $caseNumber): void
    {
        $records = AttendanceRecord::where('class_session_id', $session->id)
            ->where('status', 'present')
            ->inRandomOrder()
            ->limit(2)
            ->get();

        if ($records->count() < 2) {
            return;
        }

        [$owner, $proxy] = [$records[0], $records[1]];
        $proxy->update([
            'browser_device_token' => $owner->browser_device_token,
            'ip_address' => $owner->ip_address,
            'scanned_at' => $owner->scanned_at->copy()->addSeconds(mt_rand(20, 90)),
        ]);

        $lecturer = $session->classGroup->lecturer;
        $outcome = ['decided', 'decided', 'auto'][$caseNumber % 3];

        foreach ([[$owner, $proxy], [$proxy, $owner]] as [$record, $other]) {
            $other->loadMissing('student');
            $record->fraudFlags()->create([
                'rule' => 'device_reuse', 'risk_points' => 50,
                'details' => "The same browser/device identifier was also used to check in {$other->student->name} ({$other->student->id_number}) in this session",
            ]);

            $flaggedAt = $record->scanned_at->copy()->addMinute();
            $record->reviewActions()->forceCreate([   // forceCreate: keeps the past timestamps
                'action' => 'flagged', 'from_status' => 'present', 'to_status' => 'flagged',
                'detail' => 'Flagged for review: Shared browser/device identifier detected.',
                'created_at' => $flaggedAt, 'updated_at' => $flaggedAt,
            ]);

            if ($outcome === 'auto') {
                $resolvedAt = $flaggedAt->copy()->addHours(24);
                $status = 'auto_resolved';
                $note = null;
                $record->reviewActions()->forceCreate([   // forceCreate: keeps the past timestamps
                    'action' => 'auto_resolved', 'from_status' => 'flagged', 'to_status' => 'auto_resolved',
                    'detail' => 'No lecturer review was recorded within the review period. The attendance remains recorded as present.',
                    'created_at' => $resolvedAt, 'updated_at' => $resolvedAt,
                ]);
            } else {
                $resolvedAt = $flaggedAt->copy()->addHours(3);
                $isProxy = $record->is($proxy);
                $status = $isProxy ? 'rejected' : 'approved';
                $note = $isProxy
                    ? "Confirmed fraud by {$lecturer->shortName()} — Confirmed proxy attendance (checked in for someone else). Not counted."
                    : "Marked normal by {$lecturer->shortName()} — Verified directly with the student. Counted as present.";
                $record->reviewActions()->forceCreate([   // forceCreate: keeps the past timestamps
                    'actor_id' => $lecturer->id, 'action' => 'decision', 'from_status' => 'flagged', 'to_status' => $status,
                    'detail' => $note, 'created_at' => $resolvedAt, 'updated_at' => $resolvedAt,
                ]);
            }

            $record->update([
                'status' => $status,
                'risk_score' => 50,
                'flagged_at' => $flaggedAt,
                'reviewed_by' => $outcome === 'auto' ? null : $lecturer->id,
                'reviewed_at' => $resolvedAt,
                'review_remarks' => $note,
            ]);
        }
    }

    private function rejection(ClassSession $session, int $studentId, Carbon $now): array
    {
        [$lat, $lng, $distance] = $this->pointNear($session, mt_rand(250, 3000));

        return [
            'student_id' => $studentId,
            'class_session_id' => $session->id,
            'qr_token_id' => null,
            'reason' => 'outside_radius',
            'details' => sprintf('Distance %d m, limit %d m', $distance, $session->allowed_radius_m),
            'ip_address' => '203.106.' . mt_rand(0, 255) . '.' . mt_rand(2, 254),
            'browser_device_token' => hash('sha256', 'seed-device-' . $studentId),
            'latitude' => $lat,
            'longitude' => $lng,
            'location_accuracy_m' => mt_rand(5, 40),
            'distance_m' => $distance,
            'attempted_at' => $session->starts_at->copy()->addMinutes(mt_rand(1, 20)),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** A GPS point roughly $metres north of the venue. */
    private function pointNear(ClassSession $session, int $metres): array
    {
        $lat = $session->venue_latitude + $metres / 111320;

        return [round($lat, 7), $session->venue_longitude, $metres];
    }
}
