<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('start_time');
            /*
             * PENTING (PRD § 4 — Validasi Waktu Server):
             * `deadline` dihitung SEKALI saat sesi dibuat lalu di-lock, bukan
             * `start_time + duration` yang dihitung ulang tiap request. Ini
             * menutup celah manipulasi waktu lewat Inspect Element, karena
             * nilai yang ditampilkan frontend selalu berasal dari server.
             */
            $table->dateTime('deadline');
            $table->dateTime('submit_time')->nullable();
            // ongoing | submitted | auto_submitted | expired — enum App\Enums\SessionStatus
            $table->string('status', 20)->default('ongoing');
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->nullable();
            // Counter pelanggaran dihitung di server, TIDAK dipercaya dari client
            $table->unsignedTinyInteger('violation_count')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            // Satu siswa hanya boleh punya satu sesi per ujian
            $table->unique(['exam_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_sessions');
    }
};
