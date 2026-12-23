<?php

namespace App\Console\Commands;

use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Test helper: adds one timetabled (scheduled) class, as if it came from the university's main-system timetable. */
class AddTimetableSession extends Command
{
    protected $signature = 'timetable:add
        {lecturer : Lecturer ID number, e.g. L10002}
        {--group= : Class group, e.g. "CSC3104 L1" (course code + group code)}
        {--day=today : Day of this week (mon..sun), "today", or a date YYYY-MM-DD}
        {--start=18:30 : Start time (24h HH:MM)}
        {--end=20:30 : End time (24h HH:MM)}';

    protected $description = 'Add a timetabled class session (simulates the main-system timetable) for testing';

    public function handle(): int
    {
        $lecturer = User::where('id_number', $this->argument('lecturer'))->where('role', 'lecturer')->first();
        if (! $lecturer) {
            $this->error('No lecturer with ID ' . $this->argument('lecturer') . '.');

            return self::FAILURE;
        }

        $groups = ClassGroup::with('course')->where('lecturer_id', $lecturer->id)->get()
            ->sortBy(fn ($g) => $g->course->code . ' ' . $g->group_code)->values();
        if ($groups->isEmpty()) {
            $this->error("{$lecturer->name} doesn't teach any class group.");

            return self::FAILURE;
        }

        $label = fn ($g) => $g->course->code . ' ' . $g->group_code;
        $wanted = $this->option('group');
        $group = $wanted
            ? $groups->first(fn ($g) => strcasecmp($label($g), trim($wanted)) === 0)
            : $groups->first();

        if (! $group) {
            $this->error("{$lecturer->name} doesn't teach \"{$wanted}\". Their groups: " . $groups->map($label)->join(', '));

            return self::FAILURE;
        }

        try {
            $date = $this->resolveDay($this->option('day'));
            $start = $date->copy()->setTimeFromTimeString($this->option('start'));
            $end = $date->copy()->setTimeFromTimeString($this->option('end'));
        } catch (\Throwable $e) {
            $this->error('Invalid --day/--start/--end: ' . $e->getMessage());

            return self::FAILURE;
        }
        if ($end->lte($start)) {
            $this->error('--end must be after --start.');

            return self::FAILURE;
        }

        // The room this class normally uses (prefer one linked to a saved venue)
        $usual = ClassSession::with('savedVenue')->where('class_group_id', $group->id)
            ->orderByRaw('venue_id is null')->latest('starts_at')->first();
        $venue = $usual?->savedVenue;

        $session = ClassSession::firstOrCreate(
            ['class_group_id' => $group->id, 'starts_at' => $start],
            [
                'title' => 'Class - ' . $start->format('d M'),
                'venue_id' => $venue?->id,
                'venue' => $venue?->name ?? $usual?->venue ?? 'Lecture Hall A',
                'venue_latitude' => $venue?->latitude ?? $usual?->venue_latitude ?? 3.1390000,
                'venue_longitude' => $venue?->longitude ?? $usual?->venue_longitude ?? 101.6869000,
                'allowed_radius_m' => config('attendance.default_radius', 100),
                'qr_refresh_seconds' => 30,
                'ends_at' => $end,
                'status' => 'scheduled',
            ],
        );

        $this->info(($session->wasRecentlyCreated ? 'Added' : 'Already exists:') . sprintf(
            ' %s — %s (%s), %s %s – %s at %s [session #%d, %s]',
            $lecturer->name, $label($group), $group->course->name, $start->format('D j M'),
            $start->format('g:i A'), $end->format('g:i A'), $session->venue, $session->id, $session->status,
        ));

        if (! $wanted && $groups->count() > 1) {
            $this->line('Other groups for this lecturer (use --group="..."): ' . $groups->slice(1)->map($label)->join(', '));
        }

        return self::SUCCESS;
    }

    private function resolveDay(string $day): Carbon
    {
        $day = strtolower(trim($day));
        if ($day === 'today') {
            return today();
        }
        $days = ['mon' => 0, 'tue' => 1, 'wed' => 2, 'thu' => 3, 'fri' => 4, 'sat' => 5, 'sun' => 6];
        $key = substr($day, 0, 3);
        if (isset($days[$key]) && ! preg_match('/\d/', $day)) {
            return Carbon::now()->startOfWeek()->addDays($days[$key])->startOfDay();
        }

        return Carbon::createFromFormat('Y-m-d', $day)->startOfDay();
    }
}
