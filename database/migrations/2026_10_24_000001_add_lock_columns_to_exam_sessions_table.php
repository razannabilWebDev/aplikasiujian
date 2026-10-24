<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penahanan sesi karena pelanggaran layar penuh.
 *
 * `locked_at` dan `lock_sequence` sengaja dipisah dari `status`:
 *  - `locked_at` menyimpan kapan kunci terakhir dipasang (audit),
 *  - `lock_sequence` menaik setiap kunci baru dan dipakai untuk mengikat
 *    token pelepasan ke kunci yang sedang berlaku. Tanpa ini token lama
 *    yang belum terpakai bisa dipakai untuk membuka kunci berikutnya.
 *  - `release_count` menghitung berapa kali guru sudah membuka kunci.
 *    Nilai > 0 dipakai server untuk aturan "setelah dilepas, keluar lagi
 *    langsung dikunci" tanpa memberi peringatan baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dateTime('locked_at')->nullable()->after('submit_time');
            $table->unsignedSmallInteger('release_count')->default(0)->after('locked_at');
            $table->unsignedInteger('lock_sequence')->default(0)->after('release_count');

            // Dipakai `closeIdleSessions()` untuk menemukan sesi terkunci
            // yang deadline-nya sudah lewat, tanpa memindai seluruh tabel.
            $table->index(['status', 'deadline']);
        });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dropIndex(['status', 'deadline']);
            $table->dropColumn(['locked_at', 'release_count', 'lock_sequence']);
        });
    }
};
