<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Profile details. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('department', 120)->nullable()->after('phone');   // lecturers
            $table->string('position', 60)->nullable()->after('department'); // lecturers, e.g. Senior Lecturer
            $table->string('programme', 150)->nullable()->after('position'); // students
            $table->timestamp('password_changed_at')->nullable()->after('password');
        });

        // Existing (seeded) accounts: fill in what the main system would provide
        DB::table('users')->where('role', 'lecturer')->update(['department' => 'School of Computer Science']);
        DB::table('users')->where('role', 'lecturer')->where('name', 'like', 'Dr.%')->update(['position' => 'Senior Lecturer']);
        DB::table('users')->where('role', 'lecturer')->whereNull('position')->update(['position' => 'Lecturer']);
        DB::table('users')->where('role', 'student')->where('id_number', 'like', 'S2024%')
            ->update(['programme' => 'Bachelor of Computer Science (Hons) · Year 3']);
        DB::table('users')->where('role', 'student')->where('id_number', 'like', 'S2025%')
            ->update(['programme' => 'Bachelor of Computer Science (Hons) · Year 2']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'department', 'position', 'programme', 'password_changed_at']);
        });
    }
};
