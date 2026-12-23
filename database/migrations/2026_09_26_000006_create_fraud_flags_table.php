<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Each suspicious rule that fired for a check-in (one check-in can have several).
    public function up(): void
    {
        Schema::create('fraud_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained()->cascadeOnDelete();
            // qr_timing, device_reuse, ip_reuse, location, repeat_pattern
            $table->string('rule', 50);
            $table->string('details')->nullable();                     // human-readable reason for the lecturer
            $table->unsignedTinyInteger('risk_points')->default(0);
            $table->timestamps();

            $table->index('rule');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_flags');
    }
};
