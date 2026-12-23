<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** ML anomaly detection — an ADDITIONAL behavioural indicator next to the rules. */
class MlAnomalyService
{
    public const FEATURES = [
        'qr_age_ratio', 'submit_lag_s', 'start_offset_ratio', 'habit_deviation_min',
        'distance_ratio', 'gps_accuracy_m', 'shared_accounts', 'new_device',
    ];

    private const DOWN_KEY = 'ml_service_down';

    public function enabled(): bool
    {
        return (bool) config('attendance.behaviour.rules.ml_anomaly.enabled', false);
    }

    /** Only check-ins made by scanning a QR code are scored (not manual entries or demo history). */
    public function canScore(AttendanceRecord $record): bool
    {
        return $record->qr_token_id !== null && ! $record->isManual();
    }

    /**
     * Scores one check-in and stores the result.
     * @return array{score:float, threshold:float, anomaly:bool, top_features:array, model_version:string}|null
     */
    public function assess(AttendanceRecord $record, bool $force = false): ?array
    {
        if (! $this->enabled() || ! $this->canScore($record)) {
            return null;
        }
        // After a failed call, skip the service for a minute so check-ins stay fast
        if (! $force && Cache::get(self::DOWN_KEY)) {
            return null;
        }

        $features = $this->features($record);

        try {
            $response = Http::acceptJson()
                ->withOptions(['proxy' => ''])   // the service is local: never send it through a proxy
                ->connectTimeout(1)
                ->timeout((int) config('attendance.ml.timeout_seconds', 3))
                ->post(rtrim(config('attendance.ml.url'), '/') . '/score', ['features' => $features]);

            if (! $response->successful()) {
                throw new \RuntimeException('ML service returned HTTP ' . $response->status());
            }
            $result = $response->json();
        } catch (Throwable $e) {
            Cache::put(self::DOWN_KEY, true, 60);
            report($e);
            return null;
        }

        Cache::forget(self::DOWN_KEY);

        $record->forceFill([
            'ml_score' => $result['score'],
            'ml_anomaly' => (bool) $result['anomaly'],
            'ml_details' => ['features' => $features, 'top_features' => $result['top_features'] ?? [], 'threshold' => $result['threshold']],
            'ml_model_version' => $result['model_version'] ?? null,
            'ml_scored_at' => now(),
        ])->save();

        return $result;
    }

    /** Reachability check for `php artisan ml:status` / `ml:score-pending`. */
    public function health(): array
    {
        try {
            $response = Http::acceptJson()
                ->withOptions(['proxy' => ''])
                ->connectTimeout(3)->timeout(15)   // not time-critical; allow a slow first start
                ->get(rtrim(config('attendance.ml.url'), '/') . '/health');

            $data = $response->json();
            if (! is_array($data)) {
                return ['status' => 'unreachable', 'error' => 'Unexpected reply (HTTP ' . $response->status() . ')'];
            }

            return $data + ['http_status' => $response->status()];
        } catch (Throwable $e) {
            return ['status' => 'unreachable', 'error' => $e->getMessage()];
        }
    }

    public function features(AttendanceRecord $record): array
    {
        $record->loadMissing('classSession');
        $session = $record->classSession;
        $scanned = $record->scanned_at;
        $lookback = (int) config('attendance.behaviour.rules.repeat_flagged.lookback_days', 120);

        $duration = max(60, $session->ends_at->getTimestamp() - $session->starts_at->getTimestamp());
        $secondsIn = $scanned->getTimestamp() - $session->starts_at->getTimestamp();
        $minutesIn = $secondsIn / 60;

        // This student's earlier QR check-ins (for usual time and usual identifier)
        $history = AttendanceRecord::with('classSession:id,starts_at')
            ->where('student_id', $record->student_id)
            ->where('id', '!=', $record->id)
            ->whereNotNull('qr_token_id')
            ->where('scanned_at', '<', $scanned)
            ->where('scanned_at', '>=', $scanned->copy()->subDays($lookback))
            ->get(['id', 'class_session_id', 'scanned_at', 'browser_device_token']);

        $habitDeviation = 0.0;
        if ($history->count() >= 3) {
            $usual = $history
                ->map(fn ($h) => ($h->scanned_at->getTimestamp() - $h->classSession->starts_at->getTimestamp()) / 60)
                ->median();
            $habitDeviation = abs($minutesIn - $usual);
        }

        $newDevice = $history->count() >= 3
            && ! $history->pluck('browser_device_token')->contains($record->browser_device_token);

        $sharedAccounts = AttendanceRecord::where('class_session_id', $record->class_session_id)
            ->where('browser_device_token', $record->browser_device_token)
            ->where('student_id', '!=', $record->student_id)
            ->where('scanned_at', '<=', $scanned)
            ->distinct()
            ->count('student_id');

        $submitLag = $record->created_at
            ? $record->created_at->getTimestamp() - $scanned->getTimestamp()
            : 0;

        return [
            'qr_age_ratio' => round(min(1.5, max(0, ($record->submission_delay_s ?? $session->qr_refresh_seconds / 2) / max(1, $session->qr_refresh_seconds))), 4),
            'submit_lag_s' => (float) min(120, max(0, $submitLag)),
            'start_offset_ratio' => round(min(1.5, max(-0.5, $secondsIn / $duration)), 4),
            'habit_deviation_min' => round($habitDeviation, 2),
            'distance_ratio' => round(($record->distance_m ?? 0) / max(1, $session->allowed_radius_m), 4),
            'gps_accuracy_m' => round(min(150, (float) ($record->location_accuracy_m ?? 150)), 1),
            'shared_accounts' => $sharedAccounts,
            'new_device' => $newDevice ? 1 : 0,
        ];
    }

    public function describe(array $result): string
    {
        $reasons = collect($result['top_features'] ?? [])
            ->take(2)
            ->map(fn ($f) => $this->reason($f['feature'], (float) $f['value'], (float) $f['typical']))
            ->filter()
            ->join('; ');

        return sprintf('Anomaly score %.2f — flagged from %.2f (normal: about 0.35–0.45).',
                $result['score'], $result['threshold'])
            . ($reasons ? ' What looked unusual: ' . $reasons . '.' : '');
    }

    private function reason(string $feature, float $v, float $typical): ?string
    {
        return match ($feature) {
            'qr_age_ratio' => sprintf('scanned a QR code %d%% through its refresh time (most are scanned at about %d%%)', $v * 100, $typical * 100),
            'submit_lag_s' => sprintf('took %d s from scanning to submitting (most take about %d s)', $v, $typical),
            'start_offset_ratio' => sprintf('checked in %d%% of the way through the class (most check in at about %d%%)', $v * 100, $typical * 100),
            'habit_deviation_min' => sprintf('checked in %d min away from this student\'s usual time', $v),
            'distance_ratio' => sprintf('checked in at %d%% of the allowed distance from the venue (most are at about %d%%)', $v * 100, $typical * 100),
            'gps_accuracy_m' => sprintf('location accuracy was ±%d m (most phones report about ±%d m)', $v, $typical),
            'shared_accounts' => sprintf('this browser/device was already used by %d other account%s in this session', $v, $v == 1 ? '' : 's'),
            'new_device' => 'first check-in from this browser/device for this student',
            default => null,
        };
    }
}
