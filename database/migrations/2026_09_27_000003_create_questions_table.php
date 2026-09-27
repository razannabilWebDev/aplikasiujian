<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            // Otorisasi Guru berbasis kepemilikan (lihat QuestionPolicy)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Nilai valid dijaga enum App\Enums\QuestionType
            $table->string('type', 20)->default('multiple_choice');
            $table->longText('text');
            $table->string('image_path')->nullable();
            // { "A": "...", "B": "...", "C": "...", "D": "..." }
            $table->json('options_json')->nullable();
            $table->string('correct_answer', 10)->nullable();
            // Kategori/bab untuk pencarian (PRD § 2D)
            $table->string('category', 100)->nullable();
            $table->unsignedSmallInteger('default_points')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['subject_id', 'type']);
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
