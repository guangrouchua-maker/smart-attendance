<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->enum('status', ['present', 'flagged', 'approved', 'rejected', 'auto_resolved'])
                ->default('present')->change();
            $table->timestamp('flagged_at')->nullable()->after('analysed_at');
        });

        Schema::create('review_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); // null = System
            $table->string('action', 20);              // flagged, decision, auto_resolved
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('detail', 500)->nullable();
            $table->timestamps();

            $table->index(['attendance_record_id', 'created_at']);
        });

        // Records flagged before this migration: start their review period and history now
        $existing = DB::table('attendance_records')->where('status', 'flagged')->whereNull('flagged_at')->get(['id', 'analysed_at']);
        foreach ($existing as $record) {
            $at = $record->analysed_at ?? now();
            DB::table('attendance_records')->where('id', $record->id)->update(['flagged_at' => $at]);
            DB::table('review_actions')->insert([
                'attendance_record_id' => $record->id,
                'actor_id' => null,
                'action' => 'flagged',
                'from_status' => 'present',
                'to_status' => 'flagged',
                'detail' => 'Flagged for review by the behaviour analysis.',
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_actions');

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn('flagged_at');
            $table->enum('status', ['present', 'flagged', 'approved', 'rejected'])->default('present')->change();
        });
    }
};
