<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\FraudFlag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lecturer review of suspicious (flagged) attendance. */
class ReviewService
{
    /** Map database status -> status name used by the review page. */
    public const PAGE_STATUS = [
        'flagged' => 'pending',
        'approved' => 'normal',
        'rejected' => 'fraud',
        'auto_resolved' => 'auto-resolved',
    ];

    /** Every record that was ever flagged, in class groups this lecturer teaches. */
    public function recordsFor(User $lecturer): Builder
    {
        return AttendanceRecord::query()
            ->whereHas('fraudFlags')
            ->whereHas('classSession.classGroup', fn ($q) => $q->where('lecturer_id', $lecturer->id));
    }

    public function pendingCount(User $lecturer): int
    {
        $this->autoResolveOverdue();

        return $this->recordsFor($lecturer)->where('status', 'flagged')->count();
    }

    /** Closes out flags nobody reviewed within the review period (run whenever review data is loaded). */
    public function autoResolveOverdue(): int
    {
        $hours = config('attendance.review.auto_resolve_hours');
        $overdue = AttendanceRecord::where('status', 'flagged')
            ->where('flagged_at', '<=', now()->subHours($hours))
            ->get();

        foreach ($overdue as $record) {
            DB::transaction(function () use ($record) {
                $record->update(['status' => 'auto_resolved', 'reviewed_by' => null, 'reviewed_at' => now()]);
                $record->reviewActions()->create([
                    'actor_id' => null,
                    'action' => 'auto_resolved',
                    'from_status' => 'flagged',
                    'to_status' => 'auto_resolved',
                    'detail' => 'No lecturer review was recorded within the review period. The attendance remains recorded as present.',
                ]);
            });

            // "Checked in (being confirmed)" → "Present" for the student (in-app only; this runs during page loads)
            app(NotificationService::class)->statusChanged($record, 'flagged', 'auto_resolved', null, by: 'system', email: false);
        }

        return $overdue->count();
    }

    /**
     * @return Collection<AttendanceRecord> the updated records
     */
    public function decide(User $lecturer, array $ids, string $action, string $reason, bool $bulk = false): Collection
    {
        $newStatus = $action === 'normal' ? 'approved' : 'rejected';
        $records = $this->recordsFor($lecturer)->whereIn('id', $ids)->get();

        foreach ($records as $record) {
            // Bulk actions only apply to records still pending
            if ($bulk && $record->status !== 'flagged') {
                continue;
            }

            $previous = $record->status;
            $note = sprintf('%s by %s — %s %s',
                $action === 'normal' ? 'Marked normal' : 'Confirmed fraud',
                $lecturer->shortName(),
                rtrim($reason, '.') . '.',
                $action === 'normal' ? 'Counted as present.' : 'Not counted.'
            );
            if ($previous === 'approved' || $previous === 'rejected') {
                $note .= $previous === 'approved' ? ' (Previously marked normal.)' : ' (Previously confirmed fraud.)';
            } elseif ($previous === 'auto_resolved') {
                $note .= ' (Previously auto-resolved.)';
            }

            DB::transaction(function () use ($record, $lecturer, $newStatus, $previous, $note) {
                $record->update([
                    'status' => $newStatus,
                    'reviewed_by' => $lecturer->id,
                    'reviewed_at' => now(),
                    'review_remarks' => $note,
                ]);
                $record->reviewActions()->create([
                    'actor_id' => $lecturer->id,
                    'action' => 'decision',
                    'from_status' => $previous,
                    'to_status' => $newStatus,
                    'detail' => $note,
                ]);
            });

            // Tell the student about the outcome if their status changed (never that it was flagged)
            app(NotificationService::class)->statusChanged($record, $previous, $newStatus,
                $newStatus === 'rejected' ? $reason : null);
        }

        return $records->map->fresh();
    }

    /** Shape of one record for the review page's JavaScript. */
    public function toArray(AttendanceRecord $r): array
    {
        $r->loadMissing(['student', 'classSession.classGroup.course', 'fraudFlags', 'reviewActions.actor']);
        $session = $r->classSession;
        $group = $session->classGroup;
        $actions = $r->reviewActions;
        $lastDecision = $actions->where('action', 'decision')->last();

        $indicators = $r->fraudFlags->map(fn (FraudFlag $f) => array_filter([
            'rule' => $f->rule,
            'title' => $f->title(),
            'detail' => $f->details,
            'severity' => $f->severity(),
            'deviceIP' => in_array($f->rule, ['device_reuse', 'ip_reuse']) ? $r->ip_address : null,
            'identifier' => $f->rule === 'device_reuse' ? $this->shortIdentifier($r) : null,
        ], fn ($v) => $v !== null))->values();

        return [
            'id' => $r->id,
            'name' => $r->student->name,
            'studentId' => $r->student->id_number,
            'initials' => $r->student->initials(),
            'course' => $group->course->name,
            'code' => $group->course->code . ' ' . $group->group_code,
            'date' => $session->starts_at->toDateString(),
            'sessionTime' => $session->starts_at->format('g:i A') . ' session',
            'venue' => $session->venue,
            'checkinTime' => $r->scanned_at->format('g:i A'),
            'deadlineAt' => ($r->flagged_at ?? $r->analysed_at)?->copy()->addHours(config('attendance.review.auto_resolve_hours'))->toIso8601String(),
            'riskScore' => $r->risk_score,
            // Evidence only (never flags on its own)
            'submissionDelay' => $r->submission_delay_s,
            'qrRefresh' => $session->qr_refresh_seconds,
            // Records sharing a browser/device identifier in the same session form one incident
            'incident' => $r->fraudFlags->contains('rule', 'device_reuse') ? [
                'key' => $session->id . ':' . $r->browser_device_token,
                'identifier' => $this->shortIdentifier($r),
                'sessionLabel' => $group->course->code . ' ' . $group->group_code . ' · ' . $session->starts_at->format('j M, g:i A'),
            ] : null,
            'distance' => $r->distance_m !== null ? (int) round($r->distance_m) : null,
            'radius' => $session->allowed_radius_m,
            'indicators' => $indicators,
            'severity' => $indicators->contains('severity', 'high') ? 'high' : 'review',
            'status' => self::PAGE_STATUS[$r->status] ?? 'pending',
            'resolvedNote' => $r->status === 'auto_resolved' ? null : $r->review_remarks,
            'resolvedAt' => $r->reviewed_at?->toIso8601String(),
            'edited' => $actions->where('action', 'decision')->count() > 1,
            'reopened' => $lastDecision && $actions->where('action', 'auto_resolved')->where('id', '<', $lastDecision->id)->isNotEmpty(),
            'history' => $actions->map(fn ($a) => [
                'date' => $a->created_at->toIso8601String(),
                'actor' => $a->actor?->name ?? 'System',
                'action' => $a->action,
                'detail' => $a->detail,
            ])->values(),
            'studentHistory' => $this->studentHistory($r),
        ];
    }

    /** Short, readable form of the (hashed) browser/device identifier, e.g. "#3F9A12C4". */
    private function shortIdentifier(AttendanceRecord $r): string
    {
        return '#' . strtoupper(substr((string) $r->browser_device_token, 0, 8));
    }

    /** The student's other recent check-ins — "previous attendance behaviour" evidence. */
    private function studentHistory(AttendanceRecord $r): array
    {
        return AttendanceRecord::with(['classSession.classGroup.course', 'fraudFlags'])
            ->where('student_id', $r->student_id)
            ->where('id', '!=', $r->id)
            ->latest('scanned_at')
            ->limit(8)
            ->get()
            ->map(function (AttendanceRecord $h) {
                $flagged = $h->fraudFlags->isNotEmpty();
                $outcome = match ($h->status) {
                    'approved' => ' — marked normal',
                    'rejected' => ' — confirmed fraud',
                    'auto_resolved' => ' — auto-resolved',
                    'flagged' => ' — pending review',
                    default => '',
                };

                return [
                    'date' => $h->scanned_at->toDateString(),
                    'time' => $h->scanned_at->format('g:i A'),
                    'course' => $h->classSession->classGroup->course->code,
                    'status' => $flagged ? 'flagged' : 'normal',
                    'note' => $flagged ? $h->fraudFlags->map->title()->unique()->join('; ') . $outcome : null,
                ];
            })
            ->all();
    }
}
