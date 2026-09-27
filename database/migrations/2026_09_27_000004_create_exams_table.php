<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            // Kode PIN 6 karakter sebagai syarat masuk ruang ujian (PRD § 2E)
            $table->string('token', 6)->unique();
            // Batas pelanggaran sebelum auto-submit (PRD § 2B)
            $table->unsignedTinyInteger('max_violations')->default(3);
            $table->boolean('random_questions')->default(false);
            $table->boolean('random_options')->default(false);
            // Guru boleh menyembunyikan nilai dari siswa (PRD § 3F)
            $table->boolean('show_score')->default(true);
            // draft | scheduled | ongoing | finished — enum App\Enums\ExamStatus
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['status', 'start_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};
