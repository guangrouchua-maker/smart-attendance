<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\FraudFlag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LecturerDashboardService
{
    public function __construct(private ReviewService $reviews)
    {
    }

    public function data(User $lecturer): array
    {
        $groupIds = $lecturer->classGroupsTaught()->pluck('id');

        // Close any open session whose end time has already passed (same rule as the sessions page)
        ClassSession::whereIn('class_group_id', $groupIds)
            ->where('status', 'open')
            ->where('ends_at', '<=', now())
            ->update(['status' => 'closed', 'closed_at' => DB::raw('ends_at')]);

        $pendingReviews = $this->reviews->pendingCount($lecturer); // also auto-resolves overdue flags

        $base = fn () => ClassSession::with('classGroup.course')->whereIn('class_group_id', $groupIds);

        // ---- Active session(s) ----
        $active = $base()->where('status', 'open')->orderBy('starts_at')->get()
            ->map(fn (ClassSession $s) => $this->sessionRow($s) + ['stats' => $s->stats()]);

        // ---- Today ----
        $heldToday = $base()->whereIn('status', ['open', 'closed'])
            ->whereDate('starts_at', today())
            ->get();
        $presentToday = AttendanceRecord::whereIn('class_session_id', $heldToday->pluck('id'))
            ->whereIn('status', AttendanceRecord::COUNTED_AS_PRESENT)
            ->count();

        // ---- Next timetabled session (shown when nothing is active) ----
        $next = $base()->where('status', 'scheduled')
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->first();

        // ---- Recent held sessions ----
        $recent = $base()->whereIn('status', ['open', 'closed'])
            ->orderByDesc('starts_at')
            ->limit(5)
            ->get()
            ->map(function (ClassSession $s) {
                $stats = $s->stats();

                return $this->sessionRow($s) + [
                    'present' => $stats['present'],
                    'enrolled' => $stats['enrolled'],
                    'flagged' => $stats['flagged'],
                ];
            });

        // ---- Flagged check-ins awaiting a decision (newest first) ----
        $flagged = $this->reviews->recordsFor($lecturer)
            ->where('status', 'flagged')
            ->with(['student:id,name,id_number', 'classSession.classGroup.course', 'fraudFlags'])
            ->latest('flagged_at')
            ->limit(3)
            ->get()
            ->map(function (AttendanceRecord $r) {
                $group = $r->classSession->classGroup;
                $flag = $r->fraudFlags->sortByDesc('risk_points')->first();

                return [
                    'student' => $r->student->name,
                    'studentId' => $r->student->id_number,
                    'course' => $group->course->name,
                    'code' => $group->course->code . ' ' . $group->group_code,
                    'when' => $this->when($r->scanned_at),
                    'indicator' => $flag ? $flag->title() : 'Flagged at check-in',
                    'indicatorCount' => $r->fraudFlags->unique('rule')->count(),
                ];
            });

        $pendingCheckins = $active->sum(fn ($s) => $s['stats']['pending']);

        return [
            'cards' => [
                'active' => $active->count(),
                'presentToday' => $presentToday,
                'heldToday' => $heldToday->count(),
                'notCheckedIn' => $pendingCheckins,
                'pendingReviews' => $pendingReviews,
            ],
            'active' => $active->values()->all(),
            'next' => $next ? $this->sessionRow($next) + [
                'canStart' => $next->starts_at->isToday(),
                'editUrl' => route('lecturer.sessions.edit', $next),
            ] : null,
            'recent' => $recent->values()->all(),
            'flagged' => $flagged->values()->all(),
        ];
    }

    private function sessionRow(ClassSession $s): array
    {
        $group = $s->classGroup;

        return [
            'id' => $s->id,
            'course' => $group->course->name,
            'code' => $group->course->code . ' ' . $group->group_code,
            'type' => ucfirst($group->type),
            'venue' => $s->venue,
            'when' => $this->when($s->starts_at),
            'time' => $s->starts_at->format('g:i A') . ' – ' . $s->ends_at->format('g:i A'),
            'status' => $s->status,
            'startsAtMs' => $s->starts_at->getTimestampMs(),
            'endsAtMs' => $s->ends_at->getTimestampMs(),
            'showUrl' => route('lecturer.sessions.show', $s),
            'rosterUrl' => route('lecturer.sessions.roster', $s),
        ];
    }

    private function when($time): string
    {
        if ($time->isToday()) {
            return 'Today, ' . $time->format('g:i A');
        }
        if ($time->isYesterday()) {
            return 'Yesterday, ' . $time->format('g:i A');
        }
        if ($time->isTomorrow()) {
            return 'Tomorrow, ' . $time->format('g:i A');
        }

        return $time->format('D, j M · g:i A');
    }
}
