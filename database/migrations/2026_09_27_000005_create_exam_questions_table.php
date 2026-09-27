<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            // Nama kolom `position` (bukan `order`) karena ORDER adalah reserved word MySQL
            $table->unsignedInteger('position')->default(0);
            $table->unsignedSmallInteger('points')->default(1);
            $table->timestamps();

            // Cegah soal yang sama masuk dua kali ke satu ujian
            $table->unique(['exam_id', 'question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_questions');
    }
};
