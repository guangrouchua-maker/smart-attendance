<?php

namespace Database\Seeders;

use App\Models\ClassGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ClassSessionSeeder extends Seeder
{
    private const VENUE_LATITUDE = 3.1390000;
    private const VENUE_LONGITUDE = 101.6869000;

    public function run(): void
    {
        $venues = [
            'lecture' => ['Lecture Hall A', 'Lecture Hall B', 'Lecture Hall C'],
            'practical' => ['Computer Lab 1', 'Computer Lab 2', 'Computer Lab 3', 'Computer Lab 4'],
            'tutorial' => ['Tutorial Room 1', 'Tutorial Room 2', 'Tutorial Room 3'],
        ];

        foreach (ClassGroup::all() as $i => $group) {
            $venueList = $venues[$group->type];
            $venue = $venueList[$i % count($venueList)];
            $hours = $group->type === 'lecture' ? 2 : 3;

            // Spread classes across Monday-Friday, 8am-4pm
            $weekday = $i % 5;
            $hour = 8 + ($i % 4) * 2;

            // Week 1 and week 2 (past, closed) + next week (upcoming)
            foreach ([-2, -1, 0] as $weekOffset) {
                $start = Carbon::now()->startOfWeek()->addWeeks($weekOffset + ($weekOffset === 0 ? 1 : 0))
                    ->addDays($weekday)->setTime($hour, 0);
                $isPast = $weekOffset < 0;

                $group->classSessions()->create([
                    'title' => 'Week ' . ($weekOffset + 3),
                    'venue' => $venue,
                    'venue_latitude' => self::VENUE_LATITUDE,
                    'venue_longitude' => self::VENUE_LONGITUDE,
                    'allowed_radius_m' => 100,
                    'starts_at' => $start,
                    'ends_at' => $start->copy()->addHours($hours),
                    'status' => $isPast ? 'closed' : 'scheduled',
                    'opened_at' => $isPast ? $start : null,
                    'closed_at' => $isPast ? $start->copy()->addHours($hours) : null,
                ]);
            }
        }
    }
}
