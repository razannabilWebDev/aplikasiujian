<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            /*
             * Bukti server bahwa peramban siswa masih hidup.
             *
             * Pelanggaran ruang ujian (pindah tab, keluar layar penuh)
             * dilaporkan DARI client, jadi klaim itu tidak bisa dipercaya
             * begitu saja. Satu-satunya hal yang bisa diverifikasi server
             * adalah "apakah request masih datang?". Kolom ini diperbarui
             * setiap kali middleware `exam.active` menyentuh sesi, sehingga
             * tidak adanya request selama ambang batas menjadi bukti bahwa
             * client dimatikan — jauh lebih kuat daripada klaim yang dikirim
             * browser. Lihat ExamSession::isClientAlive().
             */
            $table->dateTime('last_heartbeat_at')->nullable()->after('submit_time');

            // Indeks gabungan untuk mencari sesi yang client-nya diam
            // (auto-submit terjadwal, Fase 1C).
            $table->index(
                ['status', 'last_heartbeat_at'],
                'exam_sessions_status_heartbeat_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dropIndex('exam_sessions_status_heartbeat_index');
            $table->dropColumn('last_heartbeat_at');
        });
    }
};
