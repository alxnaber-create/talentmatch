<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('candidate_cv_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_document_id')->constrained('candidate_documents')->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('published_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->string('publication_reason', 500);
            $table->timestamps();
            $table->unique(['application_id', 'candidate_document_id'], 'cv_pub_app_doc_unique');
            $table->index(['company_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_cv_publications');
    }
};
