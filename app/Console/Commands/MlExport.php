<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Services\MlAnomalyService;
use Illuminate\Console\Command;

class MlExport extends Command
{
    protected $signature = 'ml:export {--path= : Output file (default ml-service/data/real_checkins.csv)}';

    protected $description = 'Export real check-in features for the ML model';

    public function handle(MlAnomalyService $ml): int
    {
        $path = $this->option('path') ?: base_path('ml-service/data/real_checkins.csv');
        @mkdir(dirname($path), 0777, true);
        $fh = fopen($path, 'w');
        fputcsv($fh, [...MlAnomalyService::FEATURES, 'rule_flag', 'ml_score', 'ml_anomaly', 'label', 'status']);

        $count = 0;
        AttendanceRecord::with('fraudFlags')->whereNotNull('qr_token_id')->orderBy('scanned_at')
            ->each(function (AttendanceRecord $r) use ($ml, $fh, &$count) {
                if ($r->isManual()) {
                    return;
                }
                $features = $ml->features($r);
                // Label from the lecturer's decision: confirmed fraud = 1, otherwise 0; still pending = blank
                $label = match ($r->status) {
                    'rejected' => 1,
                    'flagged' => '',
                    default => 0,
                };
                fputcsv($fh, [
                    ...array_values($features),
                    $r->fraudFlags->where('rule', '!=', 'ml_anomaly')->isNotEmpty() ? 1 : 0,
                    $r->ml_score, $r->ml_anomaly === null ? '' : (int) $r->ml_anomaly,
                    $label, $r->status,
                ]);
                $count++;
            });

        fclose($fh);
        $this->info("Exported {$count} check-in(s) to {$path}");

        return self::SUCCESS;
    }
}
