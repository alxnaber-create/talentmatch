<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type', 24)->default('candidate')->index();
            $table->string('status', 24)->default('active')->index();
            $table->string('preferred_locale', 5)->default('fr');
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('registration_number')->nullable();
            $table->string('website')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 24)->default('recruiter');
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('candidate_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('public_id', 8)->unique();
            $table->string('native_language', 2);
            $table->string('headline')->nullable();
            $table->text('summary')->nullable();
            $table->string('city')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('availability', 32)->nullable();
            $table->string('visibility', 24)->default('private')->index();
            $table->timestamps();
        });

        Schema::create('candidate_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->longText('first_name_encrypted');
            $table->longText('last_name_encrypted');
            $table->longText('email_encrypted');
            $table->longText('phone_encrypted')->nullable();
            $table->longText('address_encrypted')->nullable();
            $table->timestamps();
        });

        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('description');
            $table->string('contract_type', 32)->nullable();
            $table->string('workplace_type', 24)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('city')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'slug']);
            $table->index(['status', 'published_at']);
        });

        Schema::create('job_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('name');
            $table->string('importance', 16)->default('required');
            $table->unsignedTinyInteger('weight')->default(1);
            $table->string('minimum_level', 16)->nullable();
            $table->timestamps();
            $table->index(['job_offer_id', 'category']);
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->restrictOnDelete();
            $table->string('status', 32)->default('submitted')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['job_offer_id', 'candidate_profile_id']);
            $table->index(['candidate_profile_id', 'status']);
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 48);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('candidate_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 32)->default('cv');
            $table->string('original_disk', 32)->default('private');
            $table->string('original_path');
            $table->string('anonymized_disk', 32)->nullable();
            $table->string('anonymized_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64)->nullable();
            $table->string('processing_status', 32)->default('pending')->index();
            $table->text('processing_error')->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();
            $table->index(['candidate_profile_id', 'document_type']);
        });

        Schema::create('privacy_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 64);
            $table->string('policy_version', 32);
            $table->boolean('granted')->default(false);
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('capture_method', 32)->default('web');
            $table->timestamps();
            $table->index(['candidate_profile_id', 'purpose', 'granted']);
        });

        Schema::create('recruiter_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recruiter_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['application_id', 'company_id']);
        });

        Schema::create('candidate_cv_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('granted_at');
            $table->timestamp('expires_at')->index();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->string('grant_reason', 64)->default('candidate_pre_authorized_interest');
            $table->timestamps();
            $table->unique(['application_id', 'company_id']);
        });

        Schema::create('candidate_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_profile_id')->constrained()->cascadeOnDelete();
            $table->string('type', 48);
            $table->string('title');
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['candidate_profile_id', 'read_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('candidate_notifications');
        Schema::dropIfExists('candidate_cv_access_grants');
        Schema::dropIfExists('recruiter_interests');
        Schema::dropIfExists('privacy_consents');
        Schema::dropIfExists('candidate_documents');
        Schema::dropIfExists('application_events');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('job_requirements');
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('candidate_identities');
        Schema::dropIfExists('candidate_profiles');
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('companies');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['account_type', 'status', 'preferred_locale']);
        });
    }
};
