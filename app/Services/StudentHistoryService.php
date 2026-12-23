<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CheckinRejection;
use App\Models\ClassSession;
use App\Models\User;

class StudentHistoryService
{
    public function __construct(private StudentDashboardService $dashboard)
    {
    }

    public function data(User $student): array
    {
        $summary = $this->dashboard->data($student); // also auto-resolves and closes expired sessions

        $groups = $student->classGroups()->with('course')->get()->keyBy('id');

        $sessions = ClassSession::whereIn('class_group_id', $groups->keys())
            ->where(fn ($q) => $q->whereIn('status', ['open', 'closed'])
                ->orWhere(fn ($c) => $c->where('status', 'cancelled')->where('starts_at', '<=', now()->endOfDay())))
            ->orderByDesc('starts_at')
            ->get();

        $records = AttendanceRecord::with(['reviewActions' => fn ($q) => $q->where('action', 'manual')])
            ->where('student_id', $student->id)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->get()->keyBy('class_session_id');

        $rejections = CheckinRejection::where('student_id', $student->id)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->orderBy('attempted_at')
            ->get()->groupBy('class_session_id');

        $rows = $sessions->map(function (ClassSession $s) use ($groups, $records, $rejections) {
            $g = $groups[$s->class_group_id];
            [$status, $note] = $this->describe($s, $records->get($s->id), $rejections->get($s->id, collect()));

            return [
                'id' => $s->id,
                'groupId' => $g->id,
                'course' => $g->course->name,
                'code' => $g->course->code . ' ' . $g->group_code,
                'type' => ucfirst($g->type),
                'date' => $s->starts_at->toDateString(),
                'dateLabel' => $s->starts_at->format('j M Y'),
                'day' => $s->starts_at->format('D'),
                'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
                'venue' => $s->venue,
                'status' => $status,
                'note' => $note,
            ];
        })->values();

        return [
            'minimumRate' => $summary['minimumRate'],
            'overall' => $summary['overall'],
            'classes' => $groups->sortBy(fn ($g) => $g->course->code . $g->group_code)->map(fn ($g) => [
                'id' => $g->id,
                'label' => $g->course->name . ' (' . $g->course->code . ' ' . $g->group_code . ', ' . ucfirst($g->type) . ')',
            ])->values()->all(),
            'rows' => $rows->all(),
        ];
    }

    /** Status shown to the student + a one-line explanation. */
    private function describe(ClassSession $s, ?AttendanceRecord $r, $rejections): array
    {
        if ($s->status === 'cancelled') {
            return ['cancelled', 'Class cancelled' . ($s->cancel_reason ? ': ' . $s->cancel_reason : '') . '. Not counted in your attendance.'];
        }

        $manual = $r?->reviewActions->sortByDesc('id')->first();
        $manualReason = $manual
            ? (ManualAttendanceService::REASONS[$this->actionFor($manual->to_status)][$manual->reason] ?? null)
            : null;

        if (! $r) {
            if ($s->status === 'open') {
                return ['awaiting', 'Attendance is open now — scan the QR code in class to check in.'];
            }
            $last = $rejections->last();

            return ['absent', $last
                ? 'No attendance recorded. Your check-in at ' . $last->attempted_at->format('g:i A') . ' was not accepted: '
                    . $last->label() . ($last->details ? ' (' . $last->details . ')' : '') . '.'
                : 'No check-in recorded for this class.'];
        }

        return match (true) {
            $r->status === AttendanceRecord::EXCUSED => ['excused',
                'Excused by your lecturer' . ($manualReason ? ' — ' . $manualReason : '') . '. Not counted in your attendance rate.'],

            $r->status === 'present' && $r->isManual() => ['present',
                'Recorded as present by your lecturer' . ($manualReason ? ' — ' . $manualReason : '') . '.'],

            in_array($r->status, AttendanceRecord::COUNTED_AS_PRESENT, true) => ['present',
                $r->scanned_at ? 'Checked in at ' . $r->scanned_at->format('g:i A') . '.' : 'Recorded as present.'],

            $r->status === 'flagged' => ['pending',
                'Check-in received' . ($r->scanned_at ? ' at ' . $r->scanned_at->format('g:i A') : '')
                    . ' and being confirmed. It counts as attended once confirmed (within 24 hours).'],

            $r->status === AttendanceRecord::MARKED_ABSENT => ['absent',
                'Marked absent by your lecturer' . ($manualReason ? ' — ' . $manualReason : '') . '.'],

            // rejected = lecturer confirmed the check-in was not genuine
            default => ['absent',
                'Your check-in was reviewed by your lecturer and not accepted. Please contact your lecturer if you think this is a mistake.'],
        };
    }

    private function actionFor(?string $status): string
    {
        return match ($status) {
            AttendanceRecord::EXCUSED => 'excused',
            AttendanceRecord::MARKED_ABSENT => 'absent',
            default => 'present',
        };
    }
}
