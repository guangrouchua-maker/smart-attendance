<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Seed the application's database. */
    public function run(): void
    {
        $this->call([
            MainSystemSeeder::class,        // lecturers, students, courses, class groups (simulated main system)
            ClassSessionSeeder::class,      // sample class sessions
            VenueSeeder::class,             // each lecturer's saved venues
            AttendanceHistorySeeder::class, // past attendance, so records and reports have data
        ]);
    }
}
