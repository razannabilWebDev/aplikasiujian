<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom audit untuk peristiwa keluar layar penuh / halaman tidak terlihat.
 *
 * `counted` sengaja NULLABLE: NULL berarti "tidak relevan" untuk
 * pelanggaran biasa (klik kanan, copy, pindah tab). Untuk peristiwa
 * kunci, nilainya:
 *  - false = peringatan pertama atau getaran singkat < 1,5 detik,
 *  - true  = peristiwa yang menembus ambang dan mengunci sesi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->boolean('counted')->nullable()->after('description');
            $table->unsignedInteger('duration_ms')->nullable()->after('counted');
            $table->string('reason', 50)->nullable()->after('duration_ms');
            $table->string('device_type', 20)->nullable()->after('reason');
            $table->string('strategy', 20)->nullable()->after('device_type');

            $table->index(['session_id', 'strategy']);
        });
    }

    public function down(): void
    {
        Schema::table('violations', function (Blueprint $table) {
            $table->dropIndex(['session_id', 'strategy']);
            $table->dropColumn(['counted', 'duration_ms', 'reason', 'device_type', 'strategy']);
        });
    }
};
