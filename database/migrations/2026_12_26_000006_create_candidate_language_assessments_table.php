<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('candidate_language_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('native_language', 2);
            $table->json('audio_paths')->nullable();
            $table->timestamp('audio_submitted_at')->nullable();
            $table->json('quiz_questions')->nullable();
            $table->json('quiz_answers')->nullable();
            $table->timestamp('quiz_started_at')->nullable();
            $table->timestamp('quiz_completed_at')->nullable();
            $table->unsignedTinyInteger('quiz_score')->nullable();
            $table->string('english_level', 2)->nullable();
            $table->string('native_level', 2)->nullable();
            $table->string('status', 24)->default('in_progress');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_language_assessments');
    }
};
