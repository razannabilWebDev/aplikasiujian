<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token sekali pakai untuk membuka sesi yang terkunci.
 *
 * Yang disimpan hanya HASH SHA-256, bukan token mentah. Token mentah
 * hanya muncul sekali di flash message guru dan tidak pernah ditulis ke
 * log. `lock_sequence` mengikat token ke kunci yang sedang berlaku,
 * sehingga token dari kunci lama tidak bisa membuka kunci baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_release_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('issued_by')->constrained('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('lock_sequence')->default(0);
            $table->text('reason')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['session_id', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_release_tokens');
    }
};
