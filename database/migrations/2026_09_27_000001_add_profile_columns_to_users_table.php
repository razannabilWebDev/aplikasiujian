<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom profil & RBAC untuk tabel `users` bawaan.
 *
 * Catatan: identifier login utama adalah `username` (NIS/NIP), bukan email.
 * `email` sengaja dibiarkan nullable — siswa umumnya tidak punya email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->unique()->after('id');
            // Nilai valid dijaga oleh enum App\Enums\UserRole lewat cast model.
            $table->string('role', 20)->default('siswa')->index()->after('password');
            // Kelas untuk siswa (design: "Kelas" sebagai kategori bank soal)
            $table->string('class_name', 50)->nullable()->after('role');
        });

        // Email jadi opsional: identifier login utama adalah `username`,
        // dan siswa umumnya tidak memiliki alamat email.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'role', 'class_name']);
        });
    }
};
