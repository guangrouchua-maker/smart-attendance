<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One behavioural indicator that fired for a check-in (see BehaviourAnalysisService). */
#[Fillable(['attendance_record_id', 'rule', 'details', 'risk_points'])]
class FraudFlag extends Model
{
    /** How each rule is shown to the lecturer. 'high' = strong signal, 'review' = weaker signal. */
    public const RULES = [
        'device_reuse' => [
            'title' => 'Shared browser/device identifier detected',
            'severity' => 'high',
            'description' => 'The same browser/device identifier was used to check in more than one student account in the same session. It identifies a browser environment, not a physical phone.',
        ],
        'repeat_flagged' => [
            'title' => 'Repeated suspicious attendance pattern',
            'severity' => 'high',
            'description' => 'Context for a check-in that another indicator flagged: the student already has several earlier flagged check-ins (records you marked normal are not counted). It never flags a check-in on its own, but makes this one high severity.',
        ],
        'new_device' => [
            'title' => 'Check-in from a new browser/device identifier',
            'severity' => 'review',
            'description' => 'The student has an established check-in history, but used a device never seen for them before. Can also be a new phone, a different browser or cleared browser data.',
        ],
        'ip_reuse' => [
            'title' => 'Same network (IP address) as other students',
            'severity' => 'review',
            'description' => 'Several students checked in from the same IP address in the same session. Common on campus Wi-Fi, so it is a weaker signal.',
        ],
        'ml_anomaly' => [
            'title' => 'Unusual check-in pattern (ML anomaly detection)',
            'severity' => 'review',
            'description' => 'The machine-learning model (Isolation Forest) found this check-in unusual compared with normal check-ins — for example timing, distance, GPS accuracy or the student\'s usual behaviour. It is a prompt to look closer, not proof.',
        ],
        'late_checkin_pattern' => [
            'title' => 'Repeatedly checking in near the end of class',
            'severity' => 'review',
            'description' => 'Checked in within the last minutes of class, and has done so several times before.',
        ],
    ];

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function title(): string
    {
        return self::RULES[$this->rule]['title'] ?? $this->rule;
    }

    public function severity(): string
    {
        return self::RULES[$this->rule]['severity'] ?? 'review';
    }
}
