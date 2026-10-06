<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Status aktif akun (PRD § 2H — "hapus" pengguna).
 *
 * PRD meminta admin bisa menghapus pengguna, tetapi `exam_sessions.user_id`
 * memakai `cascadeOnDelete()` dan seluruh laporan historis membaca
 * `session->user`. Menghapus baris `users` akan ikut memusnahkan riwayat
 * nilai dan log pelanggaran siswa tersebut — data yang justru wajib
 * dipertahankan untuk audit.
 *
 * Karena itu "hapus" di aplikasi ini berarti MENONAKTIFKAN: akun tetap utuh
 * di semua laporan (nama siswa tidak hilang), hanya login yang diblokir.
 *
 * `default(true)` supaya seluruh baris yang sudah ada tetap aktif tanpa
 * perlu backfill manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('class_name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn('is_active');
        });
    }
};
