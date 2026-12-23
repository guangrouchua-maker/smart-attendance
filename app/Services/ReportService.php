<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\FraudFlag;
use App\Models\User;

class ReportService
{
    /** Page status names used by the report (auto_resolved -> "auto"). */
    private const OUTCOME = [
        'flagged' => 'pending',
        'approved' => 'approved',
        'rejected' => 'rejected',
        'auto_resolved' => 'auto',
    ];

    public function data(User $lecturer): array
    {
        app(ReviewService::class)->autoResolveOverdue();

        $groups = $lecturer->classGroupsTaught()
            ->with(['course', 'students:id,name,id_number'])
            ->get()
            ->sortBy(fn ($g) => $g->course->code . $g->group_code)
            ->values();

        $sessions = ClassSession::whereIn('class_group_id', $groups->pluck('id'))
            ->whereIn('status', ['open', 'closed'])
            ->orderByDesc('starts_at')
            ->get();

        $records = AttendanceRecord::with('fraudFlags')
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->get()
            ->groupBy('class_session_id');

        $sessionRows = $sessions->map(function (ClassSession $s) use ($groups, $records) {
            $group = $groups->firstWhere('id', $s->class_group_id);
            $byStudent = $records->get($s->id, collect())->keyBy('student_id');
            $code = $group->course->code . ' ' . $group->group_code;

            // How many accounts used each browser/device identifier in this session.
            $accountsPerToken = $byStudent->groupBy('browser_device_token')->map->count();

            $flagged = $byStudent->filter(fn ($r) => $r->fraudFlags->isNotEmpty())->map(function ($r) use ($group, $accountsPerToken) {
                $student = $group->students->firstWhere('id', $r->student_id);
                $titles = $r->fraudFlags->map(fn (FraudFlag $f) => $f->title())->unique()->values();

                // Short "why was this flagged" evidence line for each indicator.
                $evidence = $r->fraudFlags->unique('rule')->map(function (FraudFlag $f) use ($r, $accountsPerToken) {
                    if ($f->rule === 'device_reuse') {
                        $n = ($accountsPerToken[$r->browser_device_token] ?? 1) - 1;
                        return $n > 0
                            ? "Same browser/device identifier as {$n} other account" . ($n === 1 ? '' : 's') . ' in this session'
                            : 'Browser/device identifier shared with another account in this session';
                    }
                    return $f->details ?: $f->title();
                })->values()->all();

                return [
                    'name' => $student?->name ?? 'Unknown student',
                    'studentId' => $student?->id_number,
                    'outcome' => self::OUTCOME[$r->status] ?? 'pending',
                    'checkinTime' => $r->scanned_at->format('g:i A'),
                    'severity' => $r->fraudFlags->contains(fn ($f) => $f->severity() === 'high') ? 'high' : 'review',
                    'reasonTitle' => $titles->join('; '),
                    'indicators' => $titles->all(),
                    'evidence' => $evidence,
                ];
            })->values();

            $roster = $group->students->map(function (User $student) use ($byStudent) {
                $r = $byStudent->get($student->id);
                $hasFlags = $r && $r->fraudFlags->isNotEmpty();

                return [
                    'name' => $student->name,
                    'studentId' => $student->id_number,
                    'initials' => $student->initials(),
                    'present' => $r && in_array($r->status, AttendanceRecord::COUNTED_AS_PRESENT, true),
                    'excused' => $r && $r->status === AttendanceRecord::EXCUSED, // left out of the rate
                    'manual' => $r && $r->entry_method === 'manual',
                    'flaggedOutcome' => $hasFlags ? (self::OUTCOME[$r->status] ?? 'pending') : null,
                ];
            })->values();

            return [
                'id' => $s->id,
                'groupId' => $group->id,
                'course' => $group->course->name,
                'code' => $code,
                'date' => $s->starts_at->toDateString(),
                'startsAt' => $s->starts_at->toIso8601String(),
                'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
                'venue' => $s->venue,
                'status' => $s->status === 'open' ? 'active' : 'completed',
                // presentCount = counted as present (present, marked normal, auto-resolved; incl.
                'presentCount' => $roster->where('present', true)->count(),
                'excusedCount' => $roster->where('excused', true)->count(),
                'manualCount' => $roster->where('manual', true)->where('present', true)->count(),
                'recordedCount' => $byStudent->whereNotIn('status', [AttendanceRecord::EXCUSED, AttendanceRecord::MARKED_ABSENT])->count(),
                'totalCount' => $roster->count(),
                'rosterUrl' => route('lecturer.sessions.roster', $s),
                'flagged' => $flagged,
                'roster' => $roster,
            ];
        });

        return [
            'lecturer' => $lecturer->name,
            'minimumRate' => config('attendance.minimum_attendance_rate', 80),
            'courses' => $groups->map(fn ($g) => [
                'id' => $g->id,
                'name' => $g->course->name,
                'code' => $g->course->code . ' ' . $g->group_code,
                'type' => ucfirst($g->type),
            ])->values(),
            'sessions' => $sessionRows->values(),
            'indicators' => collect(config('attendance.behaviour.rules', []))
                ->filter(fn ($rule) => $rule['enabled'] ?? false)
                ->keys()
                ->map(fn ($key) => FraudFlag::RULES[$key]['title'] ?? $key)
                ->values(),
        ];
    }
}
