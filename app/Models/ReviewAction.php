<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a record's history (audit trail): flag reviews and manual attendance changes. */
#[Fillable(['attendance_record_id', 'actor_id', 'action', 'from_status', 'to_status', 'reason', 'detail', 'attachment_path', 'attachment_name', 'attachment_mime'])]
class ReviewAction extends Model
{
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    /** The lecturer who acted; null means the system did it. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
