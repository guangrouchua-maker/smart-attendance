<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every check-in, with the evidence the fraud rules need and the lecturer's final decision.
    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('qr_token_id')->nullable()->constrained()->nullOnDelete();

            // Evidence captured at check-in
            $table->timestamp('scanned_at');
            $table->string('ip_address', 45);
            $table->string('device_fingerprint', 64);
            $table->text('user_agent')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('distance_m', 8, 2)->nullable();          // distance from venue

            // Result of the rule-based analysis
            $table->unsignedSmallInteger('risk_score')->default(0);
            // present = clean, flagged = waiting for lecturer, approved / rejected = lecturer's decision
            $table->enum('status', ['present', 'flagged', 'approved', 'rejected'])->default('present');

            // Lecturer review (system never auto-confirms fraud)
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_remarks')->nullable();

            $table->timestamps();

            $table->unique(['class_session_id', 'student_id']);        // one check-in per student per class
            $table->index(['class_session_id', 'device_fingerprint']); // device-reuse rule
            $table->index(['class_session_id', 'ip_address']);         // IP-reuse rule
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
