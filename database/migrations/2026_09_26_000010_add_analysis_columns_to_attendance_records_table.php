<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->decimal('location_accuracy_m', 8, 2)->nullable()->after('longitude'); // GPS accuracy reported by the phone
            $table->timestamp('analysed_at')->nullable()->after('risk_score');           // when behaviour analysis ran
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn(['location_accuracy_m', 'analysed_at']);
        });
    }
};
