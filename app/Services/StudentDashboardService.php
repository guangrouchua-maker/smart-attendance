<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StudentDashboardService
{
    public function __construct(private ReviewService $reviews)
    {
    }

    public function data(User $student): array
    {
        $this->reviews->autoResolveOverdue();

        $groups = $student->classGroups()->with('course', 'lecturer:id,name')->get()
            ->sortBy(fn ($g) => $g->course->code . $g->group_code)->values();
        $groupIds = $groups->pluck('id');

        // Close any open session whose end time has already passed
        ClassSession::whereIn('class_group_id', $groupIds)
            ->where('status', 'open')->where('ends_at', '<=', now())
            ->update(['status' => 'closed', 'closed_at' => DB::raw('ends_at')]);

        $held = ClassSession::whereIn('class_group_id', $groupIds)
            ->whereIn('status', ['open', 'closed'])
            ->orderByDesc('starts_at')
            ->get();

        $records = AttendanceRecord::where('student_id', $student->id)
            ->whereIn('class_session_id', $held->pluck('id'))
            ->get()->keyBy('class_session_id');

        // Per-session result from the student's point of view
        $results = $held->map(function (ClassSession $s) use ($records) {
            $r = $records->get($s->id);

            return [
                'session' => $s,
                'record' => $r,
                'result' => $this->result($s, $r),
            ];
        });

        // ---- Attendance rate per class and overall ----
        $perClass = $groups->map(function ($g) use ($results) {
            $mine = $results->filter(fn ($x) => $x['session']->class_group_id === $g->id);

            return [
                'course' => $g->course->name,
                'code' => $g->course->code . ' ' . $g->group_code,
                'type' => ucfirst($g->type),
                'lecturer' => $g->lecturer?->name,
            ] + $this->tally($mine);
        })->values();

        $overall = $this->tally($results);

        // ---- Open session right now ----
        $open = $held->where('status', 'open')->sortBy('starts_at')->first();
        $openInfo = null;
        if ($open) {
            $group = $groups->firstWhere('id', $open->class_group_id);
            $record = $records->get($open->id);
            $openInfo = $this->sessionInfo($open, $group) + [
                'checkedIn' => (bool) $record,
                'checkedInAt' => $record?->scanned_at?->format('g:i A'),
                'result' => $this->result($open, $record),
                'closesAtMs' => $open->ends_at->getTimestampMs(),
                'moreOpen' => $held->where('status', 'open')->count() - 1,
            ];
        }

        // ---- Next timetabled class (shown when nothing is open) ----
        $next = ClassSession::whereIn('class_group_id', $groupIds)
            ->where('status', 'scheduled')->where('ends_at', '>', now())
            ->orderBy('starts_at')->first();

        $data = [
            'minimumRate' => config('attendance.minimum_attendance_rate', 80),
            'overall' => $overall,
            'perClass' => $perClass->all(),
            'open' => $openInfo,
            'next' => $next ? $this->sessionInfo($next, $groups->firstWhere('id', $next->class_group_id)) : null,
            'recent' => $results->take(6)->map(fn ($x) => $this->sessionInfo($x['session'], $groups->firstWhere('id', $x['session']->class_group_id)) + [
                'result' => $x['result'],
                'checkedInAt' => $x['record']?->scanned_at?->format('g:i A'),
            ])->values()->all(),
        ];

        $data['version'] = md5(json_encode($data));

        return $data;
    }

    /** present | excused | pending | absent | awaiting (session still open, not checked in) */
    private function result(ClassSession $s, ?AttendanceRecord $r): string
    {
        if (! $r) {
            return $s->status === 'open' ? 'awaiting' : 'absent';
        }

        return match (true) {
            in_array($r->status, AttendanceRecord::COUNTED_AS_PRESENT, true) => 'present',
            $r->status === AttendanceRecord::EXCUSED => 'excused',
            $r->status === 'flagged' => 'pending',
            default => 'absent', // confirmed fraud or marked absent
        };
    }

    /** Attended ÷ counted sessions. */
    private function tally($results): array
    {
        $counts = $results->countBy(fn ($x) => $x['result']);
        $attended = $counts['present'] ?? 0;
        $absent = $counts['absent'] ?? 0;
        $counted = $attended + $absent + ($counts['pending'] ?? 0) + ($counts['awaiting'] ?? 0);

        return [
            'attended' => $attended,
            'absent' => $absent,
            'excused' => $counts['excused'] ?? 0,
            'pending' => $counts['pending'] ?? 0,
            'counted' => $counted,
            'rate' => $counted > 0 ? (int) round($attended / $counted * 100) : null,
        ];
    }

    private function sessionInfo(ClassSession $s, $group): array
    {
        $when = match (true) {
            $s->starts_at->isToday() => 'Today',
            $s->starts_at->isYesterday() => 'Yesterday',
            $s->starts_at->isTomorrow() => 'Tomorrow',
            default => $s->starts_at->format('D, j M'),
        };

        return [
            'course' => $group->course->name,
            'code' => $group->course->code . ' ' . $group->group_code,
            'type' => ucfirst($group->type),
            'venue' => $s->venue,
            'date' => $s->starts_at->format('j M Y'),
            'when' => $when,
            'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
        ];
    }
}
