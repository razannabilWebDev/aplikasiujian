<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Grup impor Bank Soal (PRD § 2C/2D — "folder import" di dalam folder
     * mapel).
     *
     * Satu proses simpan dari halaman pratinjau Import Word menghasilkan
     * SATU baris di sini; seluruh soal dari berkas itu menempel lewat
     * `questions.batch_id`. Manfaatnya: guru tahu soal mana datang dari
     * impor berkas yang mana (nama file + waktu), dan bisa merapikan ulang
     * satu grup sekaligus (lihat `QuestionBatchPolicy::delete`).
     *
     * Kolom `batch_id` di `questions` sengaja NULLABLE: soal yang dibuat
     * manual satu-satu dan seluruh data sebelum fitur ini tetap hidup tanpa
     * backfill — `batch_id = null` ditampilkan sebagai grup "Soal dibuat
     * manual". `nullOnDelete` dipilih daripada cascade karena penghapusan
     * grup HANYA terjadi setelah soal-soalnya soft-deleted lebih dulu
     * (`QuestionBankService::deleteBatch`) — pivot `exam_questions`
     * berjaga lewat guard "belum dipakai ujian".
     */
    public function up(): void
    {
        Schema::create('question_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Nilai valid: konstanta App\Models\QuestionBatch::SOURCE_*.
            $table->string('source', 20)->default('import');
            // Nama berkas .docx asal — murni label tampilan, bukan berkas.
            $table->string('file_name', 255)->nullable();
            $table->timestamps();

            $table->index('subject_id');
            $table->index('created_by');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('batch_id')
                ->nullable()
                ->after('subject_id')
                ->constrained('question_batches')
                ->nullOnDelete();
            $table->index('batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropIndex(['batch_id']);
        });

        Schema::dropIfExists('question_batches');
    }
};
