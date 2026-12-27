<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('application_scorecards', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->nullable()->default(null)->change();
        });

        Schema::table('application_language_reviews', function (Blueprint $table) {
            $table->unsignedTinyInteger('fluency_score')->nullable()->change();
            $table->unsignedTinyInteger('pronunciation_score')->nullable()->change();
            $table->unsignedTinyInteger('vocabulary_score')->nullable()->change();
            $table->unsignedTinyInteger('grammar_score')->nullable()->change();
            $table->unsignedTinyInteger('comprehension_score')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally irreversible: account erasure may have nulled personal
        // assessment values. Requiring them again would require fabricating data.
    }
};
