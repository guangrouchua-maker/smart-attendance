<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // How often the dynamic QR code changes for this session (15, 30 or 60 seconds).
    public function up(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->unsignedTinyInteger('qr_refresh_seconds')->default(30)->after('allowed_radius_m');
        });
    }

    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn('qr_refresh_seconds');
        });
    }
};
