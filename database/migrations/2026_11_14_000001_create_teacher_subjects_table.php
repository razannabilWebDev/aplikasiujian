<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guru pengampu mapel (PRD § 4H "Guru Pengampu Mapel").
     *
     * Pivot many-to-many Admin → Guru: satu guru boleh mengampu beberapa
     * mapel (guru yang mengajar mapel berbeda per tingkat kelas), satu mapel
     * boleh diampu beberapa guru (dua guru memegang mapel yang sama).
     *
     * Pivot ini HANYA sumber berbagi-baca: `ExamPolicy::duplicate()` memakainya
     * untuk mengizinkan guru se-mapel melihat & menyalin ujian rekan. Ia TIDAK
     * pernah melebarkan `update`/`delete`/`view` — kepemilikan per `created_by`
     * tetap menjadi tembok laporan nilai dan kunci sesi.
     *
     * Tanpa kolom tambahan: penetapan itu biner (mengampu / tidak), dan
     * `created_by` pada soal/ujian sudah mencatat siapa yang benar-benar
     * menyusunnya.
     */
    public function up(): void
    {
        Schema::create('teacher_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'subject_id']);
            $table->index('subject_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_subjects');
    }
};
