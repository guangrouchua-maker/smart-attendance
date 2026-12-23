<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Services\BehaviourAnalysisService;
use App\Services\MlAnomalyService;
use Illuminate\Console\Command;

class MlScorePending extends Command
{
    protected $signature = 'ml:score-pending {--all : Re-score every QR check-in, not only unscored ones} {--days=14 : Only check-ins from the last N days}';

    protected $description = 'Score check-ins with the ML anomaly detection service';

    public function handle(MlAnomalyService $ml, BehaviourAnalysisService $behaviour): int
    {
        if (! $ml->enabled()) {
            $this->warn('ML anomaly detection is disabled (ML_ENABLED=false).');
            return self::SUCCESS;
        }
        if ($ml->health()['status'] !== 'ok') {
            $this->error('ML service not reachable at ' . config('attendance.ml.url') . '. Start it with ml-service\\start.bat');
            return self::FAILURE;
        }

        $query = AttendanceRecord::whereNotNull('qr_token_id')
            ->where(fn ($q) => $q->whereNull('entry_method')->orWhere('entry_method', '!=', 'manual'))
            ->where('scanned_at', '>=', now()->subDays((int) $this->option('days')))
            ->orderBy('scanned_at');
        if (! $this->option('all')) {
            $query->whereNull('ml_scored_at');
        }

        $scored = $anomalies = 0;
        $query->each(function (AttendanceRecord $record) use ($behaviour, &$scored, &$anomalies) {
            $result = $behaviour->applyMl($record, force: true);
            if ($result) {
                $scored++;
                $anomalies += $result['anomaly'] ? 1 : 0;
            }
        });

        $this->info("Scored {$scored} check-in(s); {$anomalies} flagged as unusual.");

        return self::SUCCESS;
    }
}
