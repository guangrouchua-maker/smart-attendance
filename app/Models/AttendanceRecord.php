<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'class_session_id', 'student_id', 'qr_token_id', 'entry_method', 'recorded_by',
    'scanned_at', 'submission_delay_s', 'ip_address', 'browser_device_token', 'user_agent',
    'latitude', 'longitude', 'location_accuracy_m', 'distance_m',
    'risk_score', 'ml_score', 'ml_anomaly', 'ml_details', 'ml_model_version', 'ml_scored_at', 'analysed_at', 'flagged_at', 'status', 'reviewed_by', 'reviewed_at', 'review_remarks',
])]
class AttendanceRecord extends Model
{
    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'analysed_at' => 'datetime',
            'flagged_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_m' => 'float',
            'submission_delay_s' => 'float',
            'ml_score' => 'float',
            'ml_anomaly' => 'boolean',
            'ml_details' => 'array',
            'ml_scored_at' => 'datetime',
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function qrToken(): BelongsTo
    {
        return $this->belongsTo(QrToken::class);
    }

    /** Lecturer who entered or last changed this record manually. */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isManual(): bool
    {
        return $this->entry_method === 'manual';
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function fraudFlags(): HasMany
    {
        return $this->hasMany(FraudFlag::class);
    }

    public function reviewActions(): HasMany
    {
        return $this->hasMany(ReviewAction::class)->orderBy('created_at')->orderBy('id');
    }

    /** Statuses that count as attended. */
    public const COUNTED_AS_PRESENT = ['present', 'flagged', 'approved', 'auto_resolved'];

    public const EXCUSED = 'excused';
    public const MARKED_ABSENT = 'absent';
}
