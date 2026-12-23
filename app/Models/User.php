<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'id_number', 'role', 'email', 'phone', 'department', 'position', 'programme', 'password', 'password_changed_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /**
     * @use HasFactory<UserFactory>
     */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
        ];
    }

    /** Password reset email with our own wording and link. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }

    // ---- Roles ----

    public function isLecturer(): bool
    {
        return $this->role === 'lecturer';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    // ---- Display helpers ----

    private const TITLES = ['Dr.', 'Mr.', 'Ms.', 'Mrs.', 'Prof.', 'Assoc.'];

    /** Name without titles, e.g. "Dr. Aisyah Rahman" -> ["Aisyah", "Rahman"] */
    private function nameParts(): array
    {
        return array_values(array_filter(
            explode(' ', $this->name),
            fn (string $part) => $part !== '' && ! in_array($part, self::TITLES, true)
        ));
    }

    /** Avatar letters, e.g. "Dr. Aisyah Rahman" -> "AR" */
    public function initials(): string
    {
        $parts = $this->nameParts();
        $first = $parts[0] ?? '?';
        $last = count($parts) > 1 ? end($parts) : '';

        return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
    }

    /** Name for greetings: "Dr. Rahman" for titled lecturers, first name otherwise. */
    public function shortName(): string
    {
        $firstWord = explode(' ', $this->name)[0];
        $parts = $this->nameParts();

        if (in_array($firstWord, self::TITLES, true) && $parts) {
            return $firstWord . ' ' . end($parts);
        }

        return $parts[0] ?? $this->name;
    }

    /** "Good morning" / "Good afternoon" / "Good evening" based on the current time. */
    public function greeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    // ---- Relationships ----

    /** Class groups this lecturer teaches (lecture, practical or tutorial). */
    public function classGroupsTaught(): HasMany
    {
        return $this->hasMany(ClassGroup::class, 'lecturer_id');
    }

    /** Lecturer's saved venues. */
    public function venues(): HasMany
    {
        return $this->hasMany(Venue::class, 'lecturer_id');
    }

    /** Class groups this student belongs to. */
    public function classGroups(): BelongsToMany
    {
        return $this->belongsToMany(ClassGroup::class, 'class_group_student', 'student_id', 'class_group_id')->withTimestamps();
    }

    /** This student's check-ins. */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'student_id');
    }
}
