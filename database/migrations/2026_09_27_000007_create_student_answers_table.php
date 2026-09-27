<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->text('answer')->nullable();
            $table->boolean('is_doubtful')->default(false);
            // Diisi saat auto-grading (Fase 3 PRD): null = belum dinilai
            $table->boolean('is_correct')->nullable();
            $table->decimal('score', 8, 2)->nullable();
            /*
             * Randomisasi harus PERSISTEN per siswa: kalau hanya diacak ulang
             * tiap render, nilai auto-grading bisa berubah setelah reload
             * karena huruf jawaban siswa berpindah posisi.
             */
            $table->unsignedInteger('position')->default(0);
            // { "A": "C", "B": "A", "C": "D", "D": "B" } — label tampil -> label asli
            $table->json('option_map')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'question_id']);
            $table->index(['session_id', 'is_doubtful']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_answers');
    }
};
