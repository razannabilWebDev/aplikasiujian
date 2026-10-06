<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penandaan kelas untuk Bank Soal dan Ujian (PRD § 2D "Kategorisasi:
 * pencarian dan pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab").
 *
 * Dua pivot terpisah, bukan satu tabel dengan kolom polymorphic. Alasannya
 * masa pakainya berbeda: soal bisa di-soft-delete sehingga hubungannya harus
 * tetap ikut terhapus, sedangkan ujian tidak punya soft delete.
 *
 * `class_name` SENGAJA bukan foreign key ke tabel master kelas. Label kelas
 * dipakai guru secara bebas ("X-A", "XI IPA 1", "10"), dan harus bisa
 * dibandingkan dengan `users.class_name` yang juga bebas ketik — menambah
 * tabel master berarti satu kosakata lagi yang harus dijaga sinkron. Daftar
 * label yang "sudah dikenal" dihitung on-the-fly oleh
 * `ClassTagService::knownLabels()`.
 *
 * Panjang 50 = sama persis dengan `users.class_name` supaya label yang sama
 * bisa dipakai di kedua sisi tanpa ada yang terpotong.
 *
 * TIDAK ada backfill: soal/ujian yang belum ditagih berarti "berlaku untuk
 * semua kelas", yaitu perilaku yang sama dengan sebelum fitur ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_classes', function (Blueprint $table) {
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('class_name', 50);
            // Cegah label yang sama tercatat dua kali untuk satu soal.
            // Collation MySQL/MariaDB default case-insensitive, jadi
            // "X-A" dan "x-a" bentrok di sini juga — lapisan kedua
            // setelah normalisasi di App\Support\ClassLabel.
            $table->unique(['question_id', 'class_name']);
            // Filter daftar Bank Soal menyaring lewat kolom ini.
            $table->index('class_name');
        });

        Schema::create('exam_classes', function (Blueprint $table) {
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('class_name', 50);
            $table->unique(['exam_id', 'class_name']);
            $table->index('class_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_classes');
        Schema::dropIfExists('question_classes');
    }
};
