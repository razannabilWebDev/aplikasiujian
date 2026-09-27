<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('exam_sessions')->cascadeOnDelete();
            // tab_switch | fullscreen_exit | right_click | copy | paste | devtools
            // (enum App\Enums\ViolationType)
            $table->string('violation_type', 30);
            $table->text('description')->nullable();
            // Nama `occurred_at` (bukan `timestamp`) agar tidak bentrok dgn tipe data MySQL
            $table->dateTime('occurred_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['session_id', 'violation_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('violations');
    }
};
