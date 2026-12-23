<?php

namespace Database\Seeders;

use App\Models\ClassSession;
use App\Models\Venue;
use Illuminate\Database\Seeder;

/** Gives every lecturer saved venues for the rooms their classes use, and links the seeded sessions to them. */
class VenueSeeder extends Seeder
{
    public function run(): void
    {
        ClassSession::with('classGroup')->orderByDesc('starts_at')->get()
            ->each(function (ClassSession $session) {
                $venue = Venue::firstOrCreate(
                    ['lecturer_id' => $session->classGroup->lecturer_id, 'name' => $session->venue],
                    ['latitude' => $session->venue_latitude, 'longitude' => $session->venue_longitude],
                );
                $session->update(['venue_id' => $venue->id]);
            });
    }
}
