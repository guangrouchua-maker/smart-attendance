<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A check-in attempt rejected by the Attendance Verification Module. */
#[Fillable([
    'student_id', 'class_session_id', 'qr_token_id', 'reason', 'details',
    'ip_address', 'browser_device_token', 'latitude', 'longitude',
    'location_accuracy_m', 'distance_m', 'attempted_at',
])]
class CheckinRejection extends Model
{
    public const LOCATION_DENIED = 'location_denied';
    public const QR_INVALID = 'qr_invalid';
    public const QR_EXPIRED = 'qr_expired';
    public const NOT_ENROLLED = 'not_enrolled';
    public const SESSION_INACTIVE = 'session_inactive';
    public const OUTSIDE_RADIUS = 'outside_radius';
    public const DUPLICATE = 'duplicate';

    /** Short labels for lecturer screens and reports. */
    public const LABELS = [
        self::LOCATION_DENIED => 'Location access denied',
        self::QR_INVALID => 'Invalid QR code',
        self::QR_EXPIRED => 'Expired QR code',
        self::NOT_ENROLLED => 'Not enrolled in this class',
        self::SESSION_INACTIVE => 'Session not active',
        self::OUTSIDE_RADIUS => 'Outside permitted area',
        self::DUPLICATE => 'Duplicate check-in',
    ];

    protected function casts(): array
    {
        return [
            'attempted_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_m' => 'float',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->reason] ?? $this->reason;
    }
}
