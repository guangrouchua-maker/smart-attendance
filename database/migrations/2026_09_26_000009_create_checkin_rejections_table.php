<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Log of check-ins rejected by the Attendance Verification Module and why.
    public function up(): void
    {
        Schema::create('checkin_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('class_session_id')->nullable()->constrained()->nullOnDelete(); // unknown if the QR code was invalid
            $table->foreignId('qr_token_id')->nullable()->constrained()->nullOnDelete();
            // location_denied, qr_invalid, qr_expired, not_enrolled, session_inactive, outside_radius, duplicate
            $table->string('reason', 30);
            $table->string('details')->nullable();                  // e.g. "Distance 340 m, limit 25 m"
            $table->string('ip_address', 45)->nullable();
            $table->string('device_fingerprint', 64)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('location_accuracy_m', 8, 2)->nullable();
            $table->decimal('distance_m', 10, 2)->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();

            $table->index(['class_session_id', 'reason']);
            $table->index(['student_id', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkin_rejections');
    }
};
