<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->renameColumn('device_fingerprint', 'browser_device_token');
            $table->decimal('submission_delay_s', 6, 2)->nullable()->after('scanned_at');
        });

        Schema::table('checkin_rejections', function (Blueprint $table) {
            $table->renameColumn('device_fingerprint', 'browser_device_token');
        });
    }

    public function down(): void
    {
        Schema::table('checkin_rejections', function (Blueprint $table) {
            $table->renameColumn('browser_device_token', 'device_fingerprint');
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('submission_delay_s');
            $table->renameColumn('browser_device_token', 'device_fingerprint');
        });
    }
};
