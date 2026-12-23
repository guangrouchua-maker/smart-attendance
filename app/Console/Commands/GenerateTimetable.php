<?php

namespace App\Console\Commands;

use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GenerateTimetable extends Command
{
    protected $signature = 'timetable:generate
        {--weeks=8 : How many weeks ahead (from this week)}
        {--until= : Last date to create classes for, e.g. 2027-02-28 (overrides --weeks)}
        {--show= : Only print this lecturer\'s weekly timetable (e.g. L10001)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Create a clash-free weekly timetable for every class group (simulates the main-system timetable)';

    private const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
    private const STARTS = ['08:00', '10:00', '13:00', '15:00', '17:00'];  // 2-hour classes, lunch 12–1
    private const HOURS = 2;

    public function handle(): int
    {
        $groups = ClassGroup::with(['course', 'lecturer', 'students:id'])->get()
            ->sortBy([fn ($a, $b) => ($a->type === 'lecture' ? 0 : 1) <=> ($b->type === 'lecture' ? 0 : 1),
                      fn ($a, $b) => $b->students->count() <=> $a->students->count(),
                      fn ($a, $b) => strcmp($a->label(), $b->label())])
            ->values();

        $slots = $this->assignSlots($groups);
        if ($slots === null) {
            return self::FAILURE;
        }

        if ($show = $this->option('show')) {
            return $this->printLecturer($show, $groups, $slots);
        }

        $weeks = max(1, (int) $this->option('weeks'));
        $from = now();
        $until = $this->option('until')
            ? Carbon::createFromFormat('Y-m-d', $this->option('until'))->endOfDay()
            : now()->startOfWeek()->addWeeks($weeks)->endOfDay();

        $replace = ClassSession::where('source', 'timetable')
            ->whereIn('status', ['scheduled', 'cancelled'])
            ->where('starts_at', '>', $from)
            ->whereDoesntHave('attendanceRecords');

        $this->line(sprintf('%d class groups → one weekly slot each, until %s.',
            $groups->count(), $until->format('D j M Y')));
        $this->line('Upcoming timetabled classes to replace (no attendance yet): ' . (clone $replace)->count());
        if (! $this->option('force') && ! $this->confirm('Continue?', true)) {
            return self::SUCCESS;
        }

        $created = 0;
        DB::transaction(function () use ($replace, $groups, $slots, $from, $until, &$created) {
            $replace->delete();

            foreach ($groups as $group) {
                [$day, $time] = $slots[$group->id];
                $room = $this->usualRoom($group);
                $date = now()->startOfWeek()->addDays($day);

                for (; $date->lte($until); $date->addWeek()) {
                    $start = $date->copy()->setTimeFromTimeString($time);
                    if ($start->lte($from)) {
                        continue; // already started or past
                    }
                    $session = ClassSession::firstOrCreate(
                        ['class_group_id' => $group->id, 'starts_at' => $start],
                        [
                            'source' => 'timetable',
                            'title' => 'Class - ' . $start->format('d M'),
                            'venue_id' => $room['venue_id'],
                            'venue' => $room['venue'],
                            'venue_latitude' => $room['lat'],
                            'venue_longitude' => $room['lng'],
                            'allowed_radius_m' => config('attendance.default_radius', 100),
                            'qr_refresh_seconds' => 30,
                            'ends_at' => $start->copy()->addHours(self::HOURS),
                            'status' => 'scheduled',
                        ],
                    );
                    $created += $session->wasRecentlyCreated ? 1 : 0;
                }
            }
        });

        $this->info("Created {$created} timetabled classes.");
        $this->line('See a lecturer\'s week with: php artisan timetable:generate --show=L10001');

        return self::SUCCESS;
    }

    /**
     * Greedy clash-free assignment: lectures first, then larger groups.
     * @return array<int, array{0:int,1:string}>|null  group id => [day index, start time]
     */
    private function assignSlots($groups): ?array
    {
        $all = [];
        foreach (self::DAYS as $d => $_) {
            foreach (self::STARTS as $t) {
                $all[] = [$d, $t];
            }
        }
        // Prefer daytime slots; 17:00 only if needed
        usort($all, fn ($a, $b) => [$a[1] === '17:00', $a[0], $a[1]] <=> [$b[1] === '17:00', $b[0], $b[1]]);

        $lecturerBusy = [];
        $studentBusy = [];
        $result = [];

        foreach ($groups as $group) {
            $students = $group->students->pluck('id')->all();
            $order = array_merge(
                array_values(array_filter($all, fn ($s) => $s[1] !== '17:00')),
                array_values(array_filter($all, fn ($s) => $s[1] === '17:00')),
            );

            $chosen = null;
            foreach ($order as $slot) {
                $key = $slot[0] . '@' . $slot[1];
                if (isset($lecturerBusy[$group->lecturer_id][$key])) {
                    continue;
                }
                $busy = $studentBusy[$key] ?? [];
                if (array_intersect_key(array_flip($students), $busy)) {
                    continue;
                }
                $chosen = $slot;
                break;
            }

            if (! $chosen) {
                $this->error("Could not find a clash-free slot for {$group->label()}.");
                return null;
            }

            $key = $chosen[0] . '@' . $chosen[1];
            $lecturerBusy[$group->lecturer_id][$key] = true;
            foreach ($students as $s) {
                $studentBusy[$key][$s] = true;
            }
            $result[$group->id] = $chosen;
        }

        return $result;
    }

    /** The room this class normally uses (prefer one linked to the lecturer's saved venue). */
    private function usualRoom(ClassGroup $group): array
    {
        $usual = ClassSession::with('savedVenue')->where('class_group_id', $group->id)
            ->orderByRaw('venue_id is null')->latest('starts_at')->first();
        $venue = $usual?->savedVenue;

        return [
            'venue_id' => $venue?->id,
            'venue' => $venue?->name ?? $usual?->venue ?? ($group->type === 'lecture' ? 'Lecture Hall A' : 'Computer Lab 1'),
            'lat' => $venue?->latitude ?? $usual?->venue_latitude ?? 3.1390000,
            'lng' => $venue?->longitude ?? $usual?->venue_longitude ?? 101.6869000,
        ];
    }

    private function printLecturer(string $idNumber, $groups, array $slots): int
    {
        $lecturer = User::where('id_number', $idNumber)->first();
        if (! $lecturer) {
            $this->error("No user with ID {$idNumber}.");
            return self::FAILURE;
        }
        $rows = $groups->where('lecturer_id', $lecturer->id)
            ->map(fn ($g) => [$slots[$g->id][0], $slots[$g->id][1], $g])
            ->sortBy(fn ($r) => $r[0] * 100 + (int) $r[1])
            ->map(fn ($r) => [
                self::DAYS[$r[0]],
                Carbon::createFromTimeString($r[1])->format('g:i A') . ' – ' . Carbon::createFromTimeString($r[1])->addHours(self::HOURS)->format('g:i A'),
                $r[2]->label(), $r[2]->course->name, ucfirst($r[2]->type), $r[2]->students->count() . ' students',
            ])->values()->all();

        $this->info("Weekly timetable — {$lecturer->name} ({$idNumber})");
        $this->table(['Day', 'Time', 'Class', 'Course', 'Type', 'Size'], $rows);

        return self::SUCCESS;
    }
}
