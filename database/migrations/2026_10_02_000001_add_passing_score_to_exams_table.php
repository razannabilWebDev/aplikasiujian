<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * KKM (Kriteria Ketercapaian Minimum) per ujian — DESIGN_SYSTEM.md § 13
     * memakai status "Lulus KKM" / "Remidial" pada halaman Rekapitulasi
     * Nilai Ujian, dan `skills/scoring_report.md` § 2 menyebutnya sebagai
     * kolom status. Sebelum migrasi ini tidak ada tempat penyimpanan KKM
     * sama sekali, jadi aturan itu tidak bisa dihitung.
     *
     * SENGJA nullable tanpa default numerik: KKM bersifat per ujian
     * (mis. 70 untuk Matematika, 80 untuk Bahasa), jadi angka bawaan akan
     * jadi tebakan yang mengikat seluruh ujian yang sudah ada. `null` berarti
     * "belum ditetapkan guru" dan kolom Status di rekap menandainya sebagai
     * "Tanpa KKM" — bukan diam-diam dianggap tidak lulus.
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->decimal('passing_score', 5, 2)->nullable()->after('show_score');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropColumn('passing_score');
        });
    }
};
