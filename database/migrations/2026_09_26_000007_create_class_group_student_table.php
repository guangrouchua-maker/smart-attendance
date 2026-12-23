<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Which students belong to which class group (e.g. a student is in L1 and P3 of CSC3104).
    public function up(): void
    {
        Schema::create('class_group_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['class_group_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_group_student');
    }
};
