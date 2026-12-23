<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Services\MlAnomalyService;
use Illuminate\Console\Command;

/** php artisan ml:status — is the ML service reachable, and how many check-ins are scored? */
class MlStatus extends Command
{
    protected $signature = 'ml:status';

    protected $description = 'Show whether the ML anomaly detection service is running and how many check-ins it has scored';

    public function handle(MlAnomalyService $ml): int
    {
        $this->line('ML anomaly detection: ' . ($ml->enabled() ? '<info>enabled</info>' : '<comment>disabled (ML_ENABLED=false)</comment>'));
        $this->line('Service URL: ' . config('attendance.ml.url'));

        $health = $ml->health();
        if ($health['status'] === 'unreachable') {
            $this->error('Service not reachable. Start it with ml-service\\start.bat');
            $this->line('Reason: ' . $health['error']);
        } elseif (($health['status'] ?? null) !== 'ok') {
            $this->warn('Service is running but has no trained model: ' . ($health['error'] ?? 'unknown'));
        } else {
            $this->info("Service OK — model {$health['model_version']}, alert threshold {$health['threshold']}, trained on {$health['trained_rows']} check-ins");
        }

        $qr = AttendanceRecord::whereNotNull('qr_token_id');
        $this->table(['QR check-ins', 'Scored', 'Not scored yet', 'ML anomalies'], [[
            (clone $qr)->count(),
            (clone $qr)->whereNotNull('ml_scored_at')->count(),
            (clone $qr)->whereNull('ml_scored_at')->count(),
            (clone $qr)->where('ml_anomaly', true)->count(),
        ]]);

        return self::SUCCESS;
    }
}
