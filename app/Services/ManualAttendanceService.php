<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManualAttendanceService
{
    /** Resulting record status for each action. */
    public const STATUS = [
        'present' => 'present',
        'excused' => AttendanceRecord::EXCUSED,
        'absent' => AttendanceRecord::MARKED_ABSENT,
    ];

    /** Reasons the lecturer can pick, per action. */
    public const REASONS = [
        'present' => [
            'device_problem' => 'Device / phone problem',
            'technical_issue' => 'QR code or system problem',
            'verified_in_class' => 'Seen in class (verified by lecturer)',
            'other' => 'Other reason',
        ],
        'excused' => [
            'medical' => 'Medical certificate (MC)',
            'official_activity' => 'Official university activity',
            'emergency' => 'Family emergency / compassionate leave',
            'other' => 'Other valid reason',
        ],
        'absent' => [
            'recorded_by_mistake' => 'Recorded by mistake',
            'left_early' => 'Left class early',
            'not_in_class' => 'Not in class (verified by lecturer)',
            'other' => 'Other reason',
        ],
    ];

    public const ACTION_LABEL = [
        'present' => 'Marked present',
        'excused' => 'Marked excused',
        'absent' => 'Marked absent',
    ];

    public function record(
        ClassSession $session,
        User $student,
        User $lecturer,
        string $action,
        string $reason,
        ?string $note,
        ?UploadedFile $file,
    ): AttendanceRecord {
        if (! in_array($session->status, ['open', 'closed'], true)) {
            throw ValidationException::withMessages(['action' => 'Attendance can only be recorded for a session that has started.']);
        }

        $record = AttendanceRecord::with('fraudFlags')
            ->where('class_session_id', $session->id)
            ->where('student_id', $student->id)
            ->first();

        if ($record && $record->fraudFlags->isNotEmpty()) {
            throw ValidationException::withMessages([
                'action' => 'This check-in was flagged by the behaviour analysis. Decide it on the Suspicious attendance page instead.',
            ]);
        }

        $newStatus = self::STATUS[$action];
        $fromStatus = $record?->status;
        if ($record && $fromStatus === $newStatus) {
            throw ValidationException::withMessages(['action' => 'The student is already recorded as ' . $this->statusWord($newStatus) . '.']);
        }

        $reasonLabel = self::REASONS[$action][$reason];
        $detail = self::ACTION_LABEL[$action] . ' by ' . $lecturer->name . ' — ' . $reasonLabel
            . ($note ? ': ' . $note : '') . '.'
            . ($fromStatus ? ' (Previously ' . $this->statusWord($fromStatus) . '.)' : '');

        // Store the evidence file privately (never in public/): storage/app/private/attendance-evidence/...
        $attachment = null;
        if ($file) {
            $path = $file->storeAs(
                'attendance-evidence/session-' . $session->id,
                Str::uuid() . '.' . strtolower($file->getClientOriginalExtension()),
                'local',
            );
            $attachment = [
                'attachment_path' => $path,
                'attachment_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'attachment_mime' => $file->getMimeType(),
            ];
        }

        $saved = DB::transaction(function () use ($record, $session, $student, $lecturer, $newStatus, $fromStatus, $reason, $detail, $attachment) {
            if (! $record) {
                $record = AttendanceRecord::create([
                    'class_session_id' => $session->id,
                    'student_id' => $student->id,
                    'entry_method' => 'manual',
                    'recorded_by' => $lecturer->id,
                    'status' => $newStatus,
                    'risk_score' => 0,
                ]);
            } else {
                $record->update(['status' => $newStatus, 'recorded_by' => $lecturer->id]);
            }

            $record->reviewActions()->create([
                'actor_id' => $lecturer->id,
                'action' => 'manual',
                'from_status' => $fromStatus,
                'to_status' => $newStatus,
                'reason' => $reason,
                'detail' => Str::limit($detail, 500, '…'),
            ] + ($attachment ?? []));

            return $record;
        });

        app(NotificationService::class)->statusChanged($saved, $fromStatus, $newStatus,
            $reasonLabel . ($note ? ' — ' . $note : ''));

        return $saved;
    }

    private function statusWord(string $status): string
    {
        return match ($status) {
            'present', 'approved', 'auto_resolved' => 'present',
            'excused' => 'excused',
            'absent' => 'absent',
            'rejected' => 'confirmed fraud',
            'flagged' => 'pending review',
            default => $status,
        };
    }
}
