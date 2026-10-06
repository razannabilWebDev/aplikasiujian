<?php

use App\Services\UserManagementService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda "akun ini masih memakai kata sandi yang ditetapkan orang lain"
 * (tasklist 8.6 — ganti kata sandi mandiri).
 *
 * **Kenapa kolom ini perlu ada.** Impor massal (8.3) sengaja hanya punya SATU
 * kata sandi awal untuk seluruh akun, dan kolom kata sandi sengaja tidak ada
 * di CSV. Konsekuensi paling serius yang terjadi pada akun hasil impor:
 * 500 siswa berbagi satu sandi yang diketahui kepala sekolah, wali kelas, dan
 * siapa pun yang menerima berkasnya. NIS/NIP bukan rahasia — daftar siswa
 * memang dibagikan ke kelas — jadi siapa pun bisa login sebagai siswa lain.
 * Di aplikasi ujian digital ini akibatnya bukan "nilai bocor", melainkan
 * "ujian bisa dikerjakan oleh orang yang tidak terdaftar".
 *
 * Setiap akun hasil impor/admin create/admin reset karena itu ditandai
 * `true` di {@see UserManagementService}, dan middleware
 * `password.changed` menahan semua halaman sampai sandi diganti sendiri.
 *
 * **`default(false)`, bukan `default(true)`, dan itu keputusan yang disengaja:**
 * - 12 migrasi lama, 5 seeder, factory, dan 3 test Dusk yang login sebagai
 *   siswa `24001` harus tetap bisa masuk tanpa langkah tambahan.
 * - Menandai semua baris lama `true` akan memaksa setiap akun yang sudah
 *   berjalan (termasuk akun demo) mengganti sandi, padahal tidak ada bukti
 *   bahwa sandi mereka bermasalah.
 * - Kolom ini hanya bermakna "sandi ini datang dari orang lain", bukan
 *   "sandi ini lemah", jadi default yang aman adalah `false`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')
                ->default(false)
                ->after('is_active')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['must_change_password']);
            $table->dropColumn('must_change_password');
        });
    }
};
