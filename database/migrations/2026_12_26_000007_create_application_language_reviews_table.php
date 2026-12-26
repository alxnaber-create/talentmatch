<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('application_language_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('fluency_score');
            $table->unsignedTinyInteger('pronunciation_score');
            $table->unsignedTinyInteger('vocabulary_score');
            $table->unsignedTinyInteger('grammar_score');
            $table->unsignedTinyInteger('comprehension_score');
            $table->string('english_level', 2)->nullable();
            $table->string('native_level', 2)->nullable();
            $table->text('evidence_notes')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();
            $table->unique(['application_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_language_reviews');
    }
};
