<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use Illuminate\Support\Facades\DB;

class BehaviourAnalysisService
{
    public function analyse(AttendanceRecord $record): void
    {
        $rules = config('attendance.behaviour.rules');

        DB::transaction(function () use ($record, $rules) {
            if ($rules['device_reuse']['enabled']) {
                $this->checkSharedValue($record, 'browser_device_token', 'device_reuse', $rules['device_reuse']['points'], 2,
                    'The same browser/device identifier was also used to check in %s in this session');
            }

            if ($rules['ip_reuse']['enabled']) {
                $this->checkSharedValue($record, 'ip_address', 'ip_reuse', $rules['ip_reuse']['points'], $rules['ip_reuse']['min_students'],
                    'Same IP address was used to check in %s in this session');
            }

            if ($rules['new_device']['enabled']) {
                $this->checkNewDevice($record, $rules['new_device']);
            }

            if ($rules['late_checkin_pattern']['enabled']) {
                $this->checkLatePattern($record, $rules['late_checkin_pattern']);
            }

            // History is context, checked last: only for a check-in another indicator flagged
            $this->addHistoryContext($record);

            $record->update(['analysed_at' => now()]);
            $this->refreshResult($record);
        });

        // Additional indicator: ML anomaly detection.
        $this->applyMl($record);
    }

    /** Scores the check-in with the ML service and flags it if the score passes the alert threshold. */
    public function applyMl(AttendanceRecord $record, bool $force = false): ?array
    {
        $ml = app(MlAnomalyService::class);
        $result = $ml->assess($record, $force);

        if ($result && $result['anomaly'] && ! $record->fraudFlags()->where('rule', 'ml_anomaly')->exists()) {
            DB::transaction(function () use ($record, $result, $ml) {
                $this->addFlag($record, 'ml_anomaly',
                    (int) config('attendance.behaviour.rules.ml_anomaly.points', 20), $ml->describe($result));
                $this->addHistoryContext($record);
                $this->refreshResult($record);
            });
        }

        return $result;
    }

    /** Device / IP reuse: other students in the SAME session checked in with the same value. */
    private function checkSharedValue(AttendanceRecord $record, string $column, string $rule, int $points, int $minStudents, string $message): void
    {
        $others = AttendanceRecord::with('student:id,name,id_number')
            ->where('class_session_id', $record->class_session_id)
            ->where($column, $record->{$column})
            ->where('student_id', '!=', $record->student_id)
            ->get();

        if ($others->count() + 1 < $minStudents || $others->isEmpty()) {
            return;
        }

        $names = $others->map(fn ($o) => "{$o->student->name} ({$o->student->id_number})")->join(', ');
        $this->addFlag($record, $rule, $points, sprintf($message, $names));

        $record->loadMissing('student:id,name,id_number');
        foreach ($others as $other) {
            if (! $other->fraudFlags()->where('rule', $rule)->exists()) {
                $this->addFlag($other, $rule, $points, sprintf($message,
                    "{$record->student->name} ({$record->student->id_number})"));
                $this->addHistoryContext($other);
                $this->refreshResult($other);
            }
        }
    }

    private function addHistoryContext(AttendanceRecord $record): void
    {
        $cfg = config('attendance.behaviour.rules.repeat_flagged');
        if (! ($cfg['enabled'] ?? false)) {
            return;
        }
        $current = $record->fraudFlags()->where('rule', '!=', 'repeat_flagged');
        if (! $current->exists() || $record->fraudFlags()->where('rule', 'repeat_flagged')->exists()) {
            return; // nothing suspicious right now, or history already added
        }
        $this->checkRepeatFlagged($record, $cfg);
    }

    /** Student already has several earlier check-ins flagged as suspicious (not counting ones the lecturer approved). */
    private function checkRepeatFlagged(AttendanceRecord $record, array $cfg): void
    {
        $previous = AttendanceRecord::where('student_id', $record->student_id)
            ->where('id', '!=', $record->id)
            ->where('status', '!=', 'approved')
            ->where('scanned_at', '>=', now()->subDays($cfg['lookback_days']))
            ->whereHas('fraudFlags')
            ->count();

        if ($previous >= $cfg['min_previous']) {
            $this->addFlag($record, 'repeat_flagged', $cfg['points'],
                "Context: student has {$previous} earlier flagged check-ins in the last {$cfg['lookback_days']} days (raises severity; does not flag on its own)");
        }
    }

    /** Device history: an established student suddenly checks in from a device never used by them before. */
    private function checkNewDevice(AttendanceRecord $record, array $cfg): void
    {
        $previousDevices = AttendanceRecord::where('student_id', $record->student_id)
            ->where('id', '!=', $record->id)
            ->where('scanned_at', '>=', now()->subDays($cfg['lookback_days']))
            ->pluck('browser_device_token');

        if ($previousDevices->count() < $cfg['min_history']) {
            return; // no established history yet
        }

        if ($previousDevices->contains($record->browser_device_token)) {
            return; // a device this student has used before
        }

        $deviceCount = $previousDevices->unique()->count();
        $this->addFlag($record, 'new_device', $cfg['points'], sprintf(
            'First check-in from this device. The student\'s previous %d check-ins in the last %d days all came from %s.',
            $previousDevices->count(), $cfg['lookback_days'],
            $deviceCount === 1 ? '1 other device' : "{$deviceCount} other devices"
        ));
    }

    /** Checked in within the last few minutes of class, and has done so repeatedly before. */
    private function checkLatePattern(AttendanceRecord $record, array $cfg): void
    {
        $record->loadMissing('classSession');
        $minutesBeforeEnd = $record->scanned_at->diffInMinutes($record->classSession->ends_at, false);

        if ($minutesBeforeEnd > $cfg['late_window_minutes']) {
            return; // this check-in is not a late one
        }

        $previousLate = AttendanceRecord::query()
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->where('attendance_records.student_id', $record->student_id)
            ->where('attendance_records.id', '!=', $record->id)
            ->where('attendance_records.scanned_at', '>=', now()->subDays($cfg['lookback_days']))
            ->whereRaw('TIMESTAMPDIFF(MINUTE, attendance_records.scanned_at, class_sessions.ends_at) <= ?', [$cfg['late_window_minutes']])
            ->count();

        if ($previousLate >= $cfg['min_previous']) {
            $this->addFlag($record, 'late_checkin_pattern', $cfg['points'], sprintf(
                'Checked in %d min before the end of class; %d earlier check-ins were also in the last %d minutes',
                max(0, (int) floor($minutesBeforeEnd)), $previousLate, $cfg['late_window_minutes']
            ));
        }
    }

    private function addFlag(AttendanceRecord $record, string $rule, int $points, string $details): void
    {
        $record->fraudFlags()->create([
            'rule' => $rule,
            'details' => mb_strimwidth($details, 0, 255, '…'),
            'risk_points' => $points,
        ]);
    }

    /** Recalculates risk score and normal/suspicious status from the stored flags. */
    private function refreshResult(AttendanceRecord $record): void
    {
        $score = (int) $record->fraudFlags()->sum('risk_points');
        $updates = ['risk_score' => $score];

        // Only change records still awaiting a decision; never overwrite the lecturer's decision
        $becameSuspicious = $record->status === 'present' && $score >= config('attendance.behaviour.flag_threshold');
        if ($becameSuspicious) {
            $updates['status'] = 'flagged';
            $updates['flagged_at'] = now();   // starts the lecturer's review period
        }

        $record->update($updates);

        if ($becameSuspicious) {
            $titles = $record->fraudFlags()->get()->map->title()->unique()->join('; ');
            $record->reviewActions()->create([
                'actor_id' => null, // System
                'action' => 'flagged',
                'from_status' => 'present',
                'to_status' => 'flagged',
                'detail' => "Flagged for review: {$titles}.",
            ]);

            app(NotificationService::class)->checkinFlagged($record); // lecturer only
        }
    }
}
