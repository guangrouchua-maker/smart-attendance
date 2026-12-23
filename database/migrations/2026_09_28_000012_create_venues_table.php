<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lecturer_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamps();

            $table->unique(['lecturer_id', 'name']);
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->foreignId('venue_id')->nullable()->after('class_group_id')->constrained()->nullOnDelete();
        });

        // Existing data: create each lecturer's saved venues from the venues their sessions already use
        $rows = DB::table('class_sessions')
            ->join('class_groups', 'class_groups.id', '=', 'class_sessions.class_group_id')
            ->orderByDesc('class_sessions.starts_at')
            ->get(['class_sessions.id', 'class_groups.lecturer_id', 'class_sessions.venue', 'class_sessions.venue_latitude', 'class_sessions.venue_longitude']);

        $venueIds = [];
        foreach ($rows as $row) {
            $key = $row->lecturer_id . '|' . $row->venue;
            if (! isset($venueIds[$key])) {
                // Newest session first, so the most recent coordinates are kept
                $venueIds[$key] = DB::table('venues')->insertGetId([
                    'lecturer_id' => $row->lecturer_id,
                    'name' => $row->venue,
                    'latitude' => $row->venue_latitude,
                    'longitude' => $row->venue_longitude,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('class_sessions')->where('id', $row->id)->update(['venue_id' => $venueIds[$key]]);
        }
    }

    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('venue_id');
        });
        Schema::dropIfExists('venues');
    }
};
