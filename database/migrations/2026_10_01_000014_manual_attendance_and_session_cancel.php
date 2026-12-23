<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** 1. */
    public function up(): void
    {
        // ---- Attendance records ----
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->enum('status', ['present', 'flagged', 'approved', 'rejected', 'auto_resolved', 'excused', 'absent'])
                ->default('present')->change();
            $table->timestamp('scanned_at')->nullable()->change();
            $table->string('ip_address', 45)->nullable()->change();
            $table->string('browser_device_token', 64)->nullable()->change();

            // qr = student checked in by scanning; manual = entered by the lecturer
            $table->enum('entry_method', ['qr', 'manual'])->default('qr')->after('qr_token_id');
            $table->foreignId('recorded_by')->nullable()->after('entry_method')->constrained('users')->nullOnDelete();
        });

        // ---- Audit trail: reason + evidence file for manual changes ----
        Schema::table('review_actions', function (Blueprint $table) {
            $table->string('reason', 40)->nullable()->after('to_status');
            $table->string('attachment_path')->nullable()->after('detail');
            $table->string('attachment_name')->nullable()->after('attachment_path');
            $table->string('attachment_mime', 100)->nullable()->after('attachment_name');
        });

        // ---- Sessions ----
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->enum('status', ['scheduled', 'open', 'closed', 'cancelled'])->default('scheduled')->change();
            // timetable = from the university's main system; lecturer = created on "Create attendance session"
            $table->enum('source', ['timetable', 'lecturer'])->default('timetable')->after('class_group_id');
            $table->string('cancel_reason', 255)->nullable()->after('closed_at');
            $table->timestamp('cancelled_at')->nullable()->after('cancel_reason');
        });

        DB::table('class_sessions')
            ->whereNotNull('opened_at')
            ->where('title', 'like', 'Class - %')
            ->whereRaw('ABS(TIMESTAMPDIFF(SECOND, created_at, opened_at)) <= 5')
            ->update(['source' => 'lecturer']);
    }

    public function down(): void
    {
        DB::table('class_sessions')->where('status', 'cancelled')->update(['status' => 'scheduled']);
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn(['source', 'cancel_reason', 'cancelled_at']);
            $table->enum('status', ['scheduled', 'open', 'closed'])->default('scheduled')->change();
        });

        Schema::table('review_actions', function (Blueprint $table) {
            $table->dropColumn(['reason', 'attachment_path', 'attachment_name', 'attachment_mime']);
        });

        DB::table('attendance_records')->where('entry_method', 'manual')->delete();
        DB::table('attendance_records')->whereIn('status', ['excused', 'absent'])->update(['status' => 'present']);
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn('entry_method');
            $table->enum('status', ['present', 'flagged', 'approved', 'rejected', 'auto_resolved'])
                ->default('present')->change();
        });
    }
};
