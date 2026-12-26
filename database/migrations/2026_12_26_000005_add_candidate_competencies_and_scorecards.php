<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->json('skills')->nullable();
            $table->json('languages')->nullable();
            $table->unsignedTinyInteger('years_experience')->nullable();
        });

        Schema::create('application_scorecards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('breakdown');
            $table->string('algorithm_version', 24)->default('rules-v1');
            $table->timestamp('calculated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_scorecards');
        Schema::table('candidate_profiles', function (Blueprint $table) {
            $table->dropColumn(['skills', 'languages', 'years_experience']);
        });
    }
};
