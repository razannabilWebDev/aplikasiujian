<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyamakan default kolom `exams.status` dengan enum `ExamStatus`.
 *
 * Konteks (Ronde A, item A4). Kolom `exams.status` sekarang hanya
 * DITULIS, tidak pernah dibaca: status yang ditampilkan selalu dihitung dari
 * jadwal lewat `Exam::effectiveStatus()` -> `ExamStatus::fromSchedule()`,
 * dan filter daftar ujian juga memfilter `start_time`/`end_time`. Tidak
 * ada satu pun `where('status', ...)` untuk tabel `exams` di seluruh
 * aplikasi.
 *
 * Case `ExamStatus::Draft` dihapus karena tidak pernah di-assign di jalur
 * mana pun. Default kolom di migrasi asli masih `'draft'` — nilai yang kini
 * DI LUAR enum, sehingga `Exam::status` (yang di-cast ke enum) akan melempar
 * `ValueError` begitu ada baris yang lahir tanpa menyet status. Semua jalur
 * aplikasi sekarang memang menyet status, jadi default itu belum pernah
 * terpicu; tetapi itu jebakan, bukan jaminan.
 *
 * Yang diperbaiki di sini HANYA nilai default. Baris yang sudah ada tidak
 * disentuh.
 *
 * `down()` SENGAJA tidak mengembalikan default ke `'draft'`. Memulihkan
 * nilai itu hanya membuka kembali `ValueError` yang sama, sedangkan kode
 * aplikasi (`ExamStatus`) tidak ikut di-rollback — jadi `draft` akan jadi
 * nilai yang tidak punya case sama sekali. Konsekuensinya, `migrate` ->
 * `migrate:rollback` -> `migrate` tidak mengembalikan kolom ke kondisi
 * semula; default-nya tetap `'scheduled'`, dan `up()` idempoten terhadap
 * keadaan itu.
 *
 * Indeks `(status, start_time)` sengaja dibiarkan. Kolomnya masih ditulis,
 * dan membongkarnya tidak memberi manfaat apa pun sekarang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->string('status', 20)->default('scheduled')->change();
        });
    }

    public function down(): void
    {
        // Hanya merapikan baris legacy bernilai 'draft' (bila pernah ada)
        // supaya tidak meledak saat di-cast. Nilai default tidak disentuh,
        // dijelaskan di docblock di atas.
        if (! Schema::hasTable('exams') || ! Schema::hasColumn('exams', 'status')) {
            return;
        }

        DB::table('exams')->where('status', 'draft')->update(['status' => 'scheduled']);
    }
};
