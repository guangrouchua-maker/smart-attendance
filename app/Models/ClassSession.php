<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'class_group_id', 'source', 'venue_id', 'title', 'venue', 'venue_latitude', 'venue_longitude',
    'allowed_radius_m', 'qr_refresh_seconds', 'starts_at', 'ends_at',
    'status', 'opened_at', 'closed_at', 'cancel_reason', 'cancelled_at',
])]
class ClassSession extends Model
{
    protected function casts(): array
    {
        return [
            'venue_latitude' => 'float',
            'venue_longitude' => 'float',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class);
    }

    /** The saved venue this session was created from (null for a one-off location). */
    public function savedVenue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'venue_id');
    }

    public function qrTokens(): HasMany
    {
        return $this->hasMany(QrToken::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function checkinRejections(): HasMany
    {
        return $this->hasMany(CheckinRejection::class);
    }

    // ---- Status helpers ----

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Created by the lecturer on "Create attendance session" (not from the university timetable). */
    public function isLecturerCreated(): bool
    {
        return $this->source === 'lecturer';
    }

    /** A lecturer-created session can be deleted as long as nobody has attendance recorded in it. */
    public function canBeDeleted(): bool
    {
        return $this->isLecturerCreated() && ! $this->attendanceRecords()->exists();
    }

    /** A timetabled class can be cancelled before it starts (and restored while still upcoming). */
    public function canBeCancelled(): bool
    {
        return ! $this->isLecturerCreated() && $this->status === 'scheduled';
    }

    public function canBeRestored(): bool
    {
        return $this->status === 'cancelled' && $this->ends_at->isFuture();
    }

    /** Earliest moment this class may be opened (a few minutes before its start time). */
    public function opensFrom(): \Illuminate\Support\Carbon
    {
        return $this->starts_at->copy()->subMinutes((int) config('attendance.start_early_minutes', 15));
    }

    /** A timetabled class can be started from shortly before its start time until it ends. */
    public function isWithinStartWindow(): bool
    {
        return now()->between($this->opensFrom(), $this->ends_at);
    }

    /** Opens the session for check-ins now. */
    public function open(): void
    {
        $this->update(['status' => 'open', 'opened_at' => now()]);
    }

    /** Closes the session and immediately invalidates any QR code still on screen. */
    public function close(): void
    {
        $this->update(['status' => 'closed', 'closed_at' => now()]);
        $this->qrTokens()->where('expires_at', '>', now())->update(['expires_at' => now()]);
    }

    /** Auto-closes an open session once its end time has passed. */
    public function closeIfExpired(): void
    {
        if ($this->isOpen() && $this->ends_at->isPast()) {
            $this->close();
        }
    }

    /** Live counts for the lecturer's monitor. */
    public function stats(): array
    {
        $enrolled = $this->classGroup->students()->count();
        $counts = $this->attendanceRecords()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $checkedIn = $counts->sum();

        return [
            'enrolled' => $enrolled,
            'present' => ($counts['present'] ?? 0) + ($counts['approved'] ?? 0) + ($counts['auto_resolved'] ?? 0),
            'flagged' => $counts['flagged'] ?? 0,
            'excused' => $counts['excused'] ?? 0,
            'rejected' => $counts['rejected'] ?? 0,
            'pending' => max(0, $enrolled - $checkedIn),
            'rejected_attempts' => $this->checkinRejections()->count(),
        ];
    }
}
