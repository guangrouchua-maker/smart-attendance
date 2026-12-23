<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ML anomaly detection (additional to the rule-based behaviour analysis). */
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->decimal('ml_score', 5, 4)->nullable()->after('risk_score');       // Isolation Forest anomaly score (0-1)
            $table->boolean('ml_anomaly')->nullable()->after('ml_score');             // score passed the alert threshold
            $table->json('ml_details')->nullable()->after('ml_anomaly');              // features sent + top contributing features
            $table->string('ml_model_version', 40)->nullable()->after('ml_details');
            $table->timestamp('ml_scored_at')->nullable()->after('ml_model_version'); // null = not scored yet (service was down)
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn(['ml_score', 'ml_anomaly', 'ml_details', 'ml_model_version', 'ml_scored_at']);
        });
    }
};
