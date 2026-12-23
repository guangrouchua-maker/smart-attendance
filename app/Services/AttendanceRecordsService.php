<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\CheckinRejection;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Collection;

/** Data for the lecturer's "Attendance records" and "Session roster" pages. */
class AttendanceRecordsService
{
    public const HELD = ['open', 'closed'];

    /** Class groups taught by the lecturer, with their held sessions and per-student summaries. */
    public function overview(User $lecturer): array
    {
        $groups = $lecturer->classGroupsTaught()
            ->with(['course', 'students:id,name,id_number'])
            ->get()
            ->sortBy(fn ($g) => $g->course->code . $g->group_code)
            ->values();

        $sessions = ClassSession::whereIn('class_group_id', $groups->pluck('id'))
            ->whereIn('status', self::HELD)
            ->orderByDesc('starts_at')
            ->get();

        $records = AttendanceRecord::whereIn('class_session_id', $sessions->pluck('id'))
            ->withExists('fraudFlags as has_flags')
            ->get(['id', 'class_session_id', 'student_id', 'status']);
        $recordsBySession = $records->groupBy('class_session_id');

        $sessionRows = $sessions->map(function (ClassSession $s) use ($groups, $recordsBySession) {
            $group = $groups->firstWhere('id', $s->class_group_id);
            $recs = $recordsBySession->get($s->id, collect());

            return [
                'id' => $s->id,
                'groupId' => $group->id,
                'date' => $s->starts_at->toDateString(),
                'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
                'venue' => $s->venue,
                'status' => $s->status === 'open' ? 'active' : 'completed',
                'presentCount' => $recs->whereIn('status', AttendanceRecord::COUNTED_AS_PRESENT)->count(),
                'excusedCount' => $recs->where('status', AttendanceRecord::EXCUSED)->count(),
                'totalCount' => $group->students->count(),
                'flaggedCount' => $recs->where('has_flags', true)->count(),
                'rosterUrl' => route('lecturer.sessions.roster', $s),
            ];
        });

        $groupRows = $groups->map(function (ClassGroup $g) use ($sessions, $records) {
            $groupSessionIds = $sessions->where('class_group_id', $g->id)->pluck('id');
            $groupRecords = $records->whereIn('class_session_id', $groupSessionIds)->groupBy('student_id');
            $held = $groupSessionIds->count();

            $students = $g->students->map(function (User $student) use ($groupRecords, $held) {
                $recs = $groupRecords->get($student->id, collect());
                $attended = $recs->whereIn('status', AttendanceRecord::COUNTED_AS_PRESENT)->count();
                $excused = $recs->where('status', AttendanceRecord::EXCUSED)->count();
                $counted = $held - $excused; // excused sessions are left out of the rate
                $flagged = $recs->where('has_flags', true);

                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'studentId' => $student->id_number,
                    'initials' => $student->initials(),
                    'totalSessions' => $counted,
                    'heldSessions' => $held,
                    'excused' => $excused,
                    'attended' => $attended,
                    'attendanceRate' => $counted > 0 ? (int) round($attended / $counted * 100) : 0,
                    'flaggedCount' => $flagged->count(),
                    'fraudCount' => $flagged->where('status', 'rejected')->count(),
                    'pendingCount' => $flagged->where('status', 'flagged')->count(),
                ];
            })->sortBy('name')->values();

            return [
                'id' => $g->id,
                'course' => $g->course->name,
                'code' => $g->course->code . ' ' . $g->group_code,
                'type' => $g->type,
                'typeLabel' => ucfirst($g->type),
                'enrolled' => $g->students->count(),
                'studentsUrl' => route('lecturer.records.student', [$g, '__STUDENT__']),
                'students' => $students,
            ];
        });

        return ['groups' => $groupRows->all(), 'sessions' => $sessionRows->all()];
    }

    /** One student's check-in history in one class group (every held session, including absences). */
    public function studentCheckins(ClassGroup $group, User $student): array
    {
        $sessions = $group->classSessions()->whereIn('status', self::HELD)->orderByDesc('starts_at')->get();
        $records = AttendanceRecord::with(['fraudFlags', 'reviewActions.actor:id,name'])
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->where('student_id', $student->id)
            ->get()->keyBy('class_session_id');
        $rejections = CheckinRejection::whereIn('class_session_id', $sessions->pluck('id'))
            ->where('student_id', $student->id)->get()->groupBy('class_session_id');

        return $sessions->map(fn (ClassSession $s) => [
            'sessionId' => $s->id,
            'date' => $s->starts_at->toDateString(),
            'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
            'venue' => $s->venue,
            'sessionStatus' => $s->status === 'open' ? 'active' : 'completed',
            'radius' => $s->allowed_radius_m,
            'rosterUrl' => route('lecturer.sessions.roster', $s),
            'entry' => $this->entry($records->get($s->id), $rejections->get($s->id, collect())),
        ])->all();
    }

    /** Everyone enrolled in the session's class group, with their check-in result. */
    public function roster(ClassSession $session): array
    {
        $session->loadMissing('classGroup.course', 'classGroup.students:id,name,id_number');
        $records = $session->attendanceRecords()->with(['fraudFlags', 'reviewActions.actor:id,name'])->get()->keyBy('student_id');
        $rejections = $session->checkinRejections()->get()->groupBy('student_id');

        return $session->classGroup->students
            ->map(fn (User $student) => [
                'id' => $student->id,
                'name' => $student->name,
                'studentId' => $student->id_number,
                'initials' => $student->initials(),
            ] + $this->entry($records->get($student->id), $rejections->get($student->id, collect())))
            ->sortBy(fn ($row) => [$this->sortWeight($row), $row['name']])
            ->values()
            ->all();
    }

    /** One student's result for one session. outcome: null (not flagged) | pending | normal | fraud | auto-resolved */
    private function entry(?AttendanceRecord $r, Collection $rejections): array
    {
        $rejected = $rejections->map(fn (CheckinRejection $x) => [
            'reason' => $x->label(),
            'details' => $x->details,
            'time' => $x->attempted_at->format('g:i A'),
        ])->values()->all();

        if (! $r) {
            return [
                'present' => false, 'excused' => false, 'status' => 'none', 'recordId' => null,
                'outcome' => null, 'manual' => false, 'canEdit' => true, 'history' => [], 'rejections' => $rejected,
            ];
        }

        $flags = $r->fraudFlags;

        // Manual changes (who / when / why / evidence), newest first
        $history = $r->reviewActions->where('action', 'manual')->sortByDesc('id')->map(fn ($a) => [
            'detail' => $a->detail,
            'by' => $a->actor?->name ?? 'System',
            'at' => $a->created_at->format('j M Y, g:i A'),
            'evidenceUrl' => $a->attachment_path ? route('lecturer.attendance.evidence', $a) : null,
            'evidenceName' => $a->attachment_name,
        ])->values()->all();

        return [
            'present' => in_array($r->status, AttendanceRecord::COUNTED_AS_PRESENT, true),
            'excused' => $r->status === AttendanceRecord::EXCUSED,
            'status' => $r->status,
            'manual' => $r->isManual(),
            // Flagged check-ins are decided on the Suspicious attendance page, not edited here
            'canEdit' => $flags->isEmpty(),
            'history' => $history,
            'recordId' => $r->id,
            'checkinTime' => $r->scanned_at?->format('g:i A'),
            'distanceM' => $r->distance_m !== null ? (int) round($r->distance_m) : null,
            'deviceIP' => $r->ip_address,
            'submissionDelay' => $r->submission_delay_s,
            'riskScore' => $r->risk_score,
            'outcome' => $flags->isEmpty() ? null : (ReviewService::PAGE_STATUS[$r->status] ?? 'pending'),
            'indicators' => $flags->map(fn ($f) => [
                'title' => $f->title(), 'detail' => $f->details, 'severity' => $f->severity(),
            ])->values()->all(),
            'resolvedNote' => $r->status === 'auto_resolved'
                ? 'Auto-resolved — not reviewed within the review period; remains counted as present.'
                : $r->review_remarks,
            'reviewUrl' => $flags->isEmpty() ? null : route('lecturer.suspicious.index', ['record' => $r->id]),
            'rejections' => $rejected,
        ];
    }

    /** Roster order: needs attention first, then present, then absent. */
    private function sortWeight(array $row): int
    {
        return match (true) {
            $row['outcome'] === 'pending' => 0,
            $row['outcome'] !== null => 1,
            $row['present'] => 2,
            $row['excused'] => 3,
            default => 4,
        };
    }
}
