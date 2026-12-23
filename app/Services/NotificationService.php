<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\User;
use App\Notifications\AttendanceNotification;
use Illuminate\Support\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Creates the notifications students and lecturers see under the bell. */
class NotificationService
{
    // ---- Class-wide events (sent to every enrolled student in one batch insert) ----

    public function sessionStarted(ClassSession $s): void
    {
        $this->safely(function () use ($s) {
            [$code, $course] = $this->label($s);
            $this->toClass($s, fn () => [
                'kind' => 'session_started',
                'tone' => 'info',
                'title' => "Attendance is open — {$code}",
                'message' => "{$course} · {$s->venue}. Scan the QR code in class before {$s->ends_at->format('g:i A')}.",
                'url' => route('student.scan'),
                'session_id' => $s->id,
            ]);

            $this->emailClass($s,
                "Attendance is open — {$code}",
                "Attendance for {$course} ({$code}) at {$s->venue} is now open. Scan the QR code shown in class to check in before {$s->ends_at->format('g:i A')}. "
                    . 'Check-in only works in the classroom (your location is verified).',
                route('student.scan'));
        });
    }

    public function sessionCancelled(ClassSession $s): void
    {
        $this->safely(function () use ($s) {
            [$code, $course] = $this->label($s);
            $this->toClass($s, fn () => [
                'kind' => 'session_cancelled',
                'tone' => 'warning',
                'title' => "Class cancelled — {$code}",
                'message' => "{$course} on {$s->starts_at->format('D j M, g:i A')} is cancelled"
                    . ($s->cancel_reason ? ": {$s->cancel_reason}" : '') . '. It won\'t count in your attendance.',
                'url' => route('student.dashboard'),
                'session_id' => $s->id,
            ]);

            $this->emailClass($s,
                "Class cancelled — {$code}",
                "{$course} ({$code}) on {$s->starts_at->format('l, j F Y, g:i A')} at {$s->venue} has been cancelled"
                    . ($s->cancel_reason ? ": {$s->cancel_reason}" : '') . '. You don\'t need to attend, and it won\'t count in your attendance.',
                route('student.dashboard'));
        });
    }

    public function sessionRestored(ClassSession $s): void
    {
        $this->safely(function () use ($s) {
            [$code, $course] = $this->label($s);
            $this->toClass($s, fn () => [
                'kind' => 'session_restored',
                'tone' => 'info',
                'title' => "Class back on — {$code}",
                'message' => "{$course} on {$s->starts_at->format('D j M, g:i A')} is no longer cancelled and will go ahead as timetabled.",
                'url' => route('student.dashboard'),
                'session_id' => $s->id,
            ]);

            // Cancellation was emailed, so the class going ahead again is emailed too
            $this->emailClass($s,
                "Class back on — {$code}",
                "{$course} ({$code}) on {$s->starts_at->format('l, j F Y, g:i A')} at {$s->venue} is no longer cancelled and will go ahead as timetabled. Please attend as usual.",
                route('student.dashboard'));
        });
    }

    // ---- Individual students: any change of attendance status they can see ----

    /** What the student sees for each stored status (a flagged check-in looks exactly like "Present"). */
    private const STUDENT_STATUS = [
        null => 'Absent (no check-in)',
        'present' => 'Present',
        'approved' => 'Present',
        'auto_resolved' => 'Present',
        'flagged' => 'Present',
        'excused' => 'Excused',
        'absent' => 'Absent',
        'rejected' => 'Absent (check-in not accepted)',
    ];

    /**
     * The attendance status of one student in one class changed.
     * @param  string  $by  'lecturer' (manual change or review decision) or 'system' (auto-confirmed)
     */
    public function statusChanged(AttendanceRecord $r, ?string $from, string $to, ?string $reason, string $by = 'lecturer', bool $email = true): void
    {
        $this->safely(function () use ($r, $from, $to, $reason, $by, $email) {
            $fromLabel = self::STUDENT_STATUS[$from] ?? 'Absent (no check-in)';
            $toLabel = self::STUDENT_STATUS[$to] ?? ucfirst($to);
            if ($fromLabel === $toLabel || $to === 'flagged') {
                return; // nothing the student can see has changed
            }

            [$code, $course, $when] = $this->recordLabel($r);
            $reasonText = $reason ? ' Reason: ' . rtrim($reason, '.') . '.' : '';

            [$tone, $title, $message] = match (true) {
                $to === 'rejected' => ['danger', "Check-in not accepted — {$code}",
                    "Your check-in for {$course} ({$when}) was reviewed by your lecturer and not accepted, so it isn't counted as attended.{$reasonText} Please contact your lecturer if you think this is a mistake."],
                $to === 'absent' => ['danger', "Marked absent — {$code}",
                    "Your lecturer changed your attendance for {$course} ({$when}) from {$fromLabel} to Absent.{$reasonText} Please contact your lecturer if you think this is a mistake."],
                $to === 'excused' => ['info', "Marked excused — {$code}",
                    "Your lecturer changed your attendance for {$course} ({$when}) from {$fromLabel} to Excused.{$reasonText} This class isn't counted in your attendance rate."],
                $by === 'system' => ['success', "Attendance confirmed — {$code}",
                    "Your check-in for {$course} ({$when}) has been confirmed and is counted as attended."],
                $from === 'flagged' => ['success', "Attendance confirmed — {$code}",
                    "Your check-in for {$course} ({$when}) has been confirmed by your lecturer and is counted as attended."],
                default => ['success', "Marked present — {$code}",
                    "Your lecturer changed your attendance for {$course} ({$when}) from {$fromLabel} to Present.{$reasonText}"],
            };

            $this->toStudent($r->student, [
                'kind' => 'status_' . $to,
                'tone' => $tone,
                'title' => $title,
                'message' => $message,
                'url' => route('student.history'),
                'session_id' => $r->class_session_id,
            ], email: $email);
        });
    }

    // ---- Lecturer ----

    /** New flagged check-in: one notification per session, counting up while it is unread. */
    public function checkinFlagged(AttendanceRecord $r): void
    {
        $this->safely(function () use ($r) {
            $r->loadMissing('classSession.classGroup.course', 'classSession.classGroup.lecturer');
            $s = $r->classSession;
            $lecturer = $s->classGroup->lecturer;
            if (! $lecturer) {
                return;
            }
            [$code, $course] = $this->label($s);

            $existing = $lecturer->unreadNotifications()
                ->where('data->kind', 'checkin_flagged')
                ->where('data->session_id', $s->id)
                ->first();

            $count = $existing ? (int) ($existing->data['count'] ?? 1) + 1 : 1;
            $data = [
                'kind' => 'checkin_flagged',
                'tone' => 'warning',
                'title' => $count === 1 ? "Check-in flagged — {$code}" : "{$count} check-ins flagged — {$code}",
                'message' => "{$course} ({$s->starts_at->format('D j M, g:i A')}): "
                    . ($count === 1 ? '1 check-in needs' : "{$count} check-ins need") . ' your review.',
                'url' => route('lecturer.suspicious.index'),
                'session_id' => $s->id,
                'count' => $count,
            ];

            if ($existing) {
                $existing->update(['data' => $data, 'created_at' => now()]);
            } else {
                $lecturer->notifyNow(new AttendanceNotification($data), ['database']);
            }
        });
    }

    // ---- Helpers ----

    private function toStudent(?User $student, array $data, bool $email = false): void
    {
        if (! $student) {
            return;
        }
        $notification = new AttendanceNotification($data);
        $student->notifyNow($notification, ['database']);

        if ($email && $this->canEmail($student->email)) {
            try {
                $student->notifyNow($notification, ['mail']);
            } catch (Throwable $e) {
                report($e); // email problems never block the lecturer's action
            }
        }
    }

    private function emailClass(ClassSession $s, string $subject, string $text, string $url): void
    {
        $emails = $s->classGroup->students()->pluck('users.email')
            ->filter(fn ($e) => $this->canEmail($e))->values();
        if ($emails->isEmpty()) {
            return;
        }

        try {
            $html = (new MailMessage)
                ->subject($subject)
                ->greeting('Dear students,')
                ->line($text)
                ->action('Open Smart Attendance', $url)
                ->line('This is an automatic message from the Smart Attendance system.')
                ->render();

            $emails->chunk(90)->each(function ($chunk) use ($html, $subject) {
                Mail::html((string) $html, function ($m) use ($chunk, $subject) {
                    $m->to(config('mail.from.address'), config('mail.from.name'))
                        ->bcc($chunk->all())
                        ->subject($subject . ' — Smart Attendance');
                });
            });
        } catch (Throwable $e) {
            report($e); // email problems never block the lecturer's action
        }
    }

    private function canEmail(?string $email): bool
    {
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $domain = strtolower(substr(strrchr($email, '@'), 1));

        return ! in_array($domain, config('attendance.mail.skip_domains', ['demo.test']), true);
    }

    /** One notification per enrolled student, inserted in a single batch. */
    private function toClass(ClassSession $s, callable $dataFor): void
    {
        $students = $s->classGroup->students()->get(['users.id', 'users.name']);
        $now = now();

        $students->chunk(200)->each(function (Collection $chunk) use ($dataFor, $now) {
            DB::table('notifications')->insert($chunk->map(fn (User $student) => [
                'id' => (string) Str::uuid(),
                'type' => AttendanceNotification::class,
                'notifiable_type' => $student->getMorphClass(),
                'notifiable_id' => $student->id,
                'data' => json_encode($dataFor($student)),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    private function label(ClassSession $s): array
    {
        $s->loadMissing('classGroup.course');
        $g = $s->classGroup;

        return [$g->course->code . ' ' . $g->group_code, $g->course->name];
    }

    private function recordLabel(AttendanceRecord $r): array
    {
        $r->loadMissing('classSession.classGroup.course', 'student');
        [$code, $course] = $this->label($r->classSession);

        return [$code, $course, $r->classSession->starts_at->format('D j M, g:i A')];
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
