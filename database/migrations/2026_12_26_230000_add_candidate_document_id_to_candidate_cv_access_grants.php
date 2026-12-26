<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_cv_access_grants', function (Blueprint $table) {
            $table->foreignId('candidate_document_id')
                ->nullable()
                ->after('candidate_profile_id')
                ->constrained('candidate_documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('candidate_cv_access_grants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('candidate_document_id');
        });
    }
};
