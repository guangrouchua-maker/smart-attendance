<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One row per class meeting that a lecturer opens for attendance.
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();                       // e.g. "Week 3"
            $table->string('venue');                                   // e.g. "Lecture Hall A"
            $table->decimal('venue_latitude', 10, 7);
            $table->decimal('venue_longitude', 10, 7);
            $table->unsignedSmallInteger('allowed_radius_m')->default(100); // location rule
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('status', ['scheduled', 'open', 'closed'])->default('scheduled');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_sessions');
    }
};
