<?php

namespace Tests\Feature;

use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Mail\CompanyOwnershipTransferRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, string $email, string $type = 'recruiter'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'account_type' => $type,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    public function test_candidate_deletion_anonymizes_application_and_removes_private_files_and_cv_grants(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['talentmatch.private_cv_disk' => 'local']);

        $candidate = $this->user('Candidate Person', 'candidate-delete@example.test', 'candidate');
        $profile = CandidateProfile::create([
            'user_id' => $candidate->id, 'public_id' => 'CAND1234',
            'native_language' => 'fr', 'headline' => 'Personal headline',
            'summary' => 'Personal summary', 'city' => 'Paris', 'country_code' => 'FR',
            'visibility' => 'public',
        ]);
        DB::table('candidate_identities')->insert([
            'candidate_profile_id' => $profile->id,
            'first_name_encrypted' => 'encrypted-first',
            'last_name_encrypted' => 'encrypted-last',
            'email_encrypted' => 'encrypted-email',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $owner = $this->user('Recruiter', 'recruiter-owner@example.test');
        $company = Company::create([
            'name' => 'Example Co', 'slug' => 'example-co',
            'status' => 'verified', 'created_by' => $owner->id,
        ]);
        $offerId = DB::table('job_offers')->insertGetId([
            'company_id' => $company->id, 'created_by' => $owner->id,
            'title' => 'French Support', 'slug' => 'french-support',
            'description' => 'Support role', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $applicationId = DB::table('applications')->insertGetId([
            'job_offer_id' => $offerId, 'candidate_profile_id' => $profile->id,
            'status' => 'under_review', 'submitted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $original = 'candidate-cvs/'.$profile->id.'/original.docx';
        $anonymized = 'candidate-cvs/'.$profile->id.'/anonymized.docx';
        $audioPaths = [];
        foreach (['english_intro', 'english_scenario', 'english_argument', 'native_intro', 'native_scenario', 'native_argument'] as $slot) {
            $audioPaths[$slot] = 'candidate-assessments/'.$profile->id.'/'.$slot.'/audio.mp3';
            Storage::disk('local')->put($audioPaths[$slot], 'audio-'.$slot);
        }
        Storage::disk('local')->put($original, 'original');
        Storage::disk('local')->put($anonymized, 'anonymized');

        $documentId = DB::table('candidate_documents')->insertGetId([
            'candidate_profile_id' => $profile->id, 'document_type' => 'cv',
            'original_disk' => 'local', 'original_path' => $original,
            'anonymized_disk' => 'local', 'anonymized_path' => $anonymized,
            'original_filename' => 'cv.docx', 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 8, 'processing_status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacyPublicPath = 'candidate-cvs/'.$profile->id.'/legacy-public.pdf';
        Storage::disk('public')->put($legacyPublicPath, 'legacy public file');
        DB::table('candidate_documents')->insert([
            'candidate_profile_id' => $profile->id, 'document_type' => 'cv',
            'original_disk' => 'public', 'original_path' => $legacyPublicPath,
            'original_filename' => 'legacy.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 18, 'processing_status' => 'review_required',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('candidate_cv_publications')->insert([
            'application_id' => $applicationId, 'candidate_document_id' => $documentId,
            'company_id' => $company->id, 'published_by_user_id' => $owner->id,
            'published_at' => now(), 'publication_reason' => 'candidate approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('candidate_cv_access_grants')->insert([
            'application_id' => $applicationId, 'company_id' => $company->id,
            'candidate_profile_id' => $profile->id, 'candidate_document_id' => $documentId,
            'granted_by_user_id' => $owner->id, 'granted_at' => now(),
            'expires_at' => now()->addDays(7), 'grant_reason' => 'candidate_pre_authorized_interest',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('candidate_language_assessments')->insert([
            'candidate_profile_id' => $profile->id, 'native_language' => 'fr',
            'audio_paths' => json_encode($audioPaths),
            'status' => 'audio_submitted', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('privacy_consents')->insert([
            'candidate_profile_id' => $profile->id, 'purpose' => 'original_cv_sharing_after_recruiter_interest',
            'policy_version' => '2.0', 'policy_text' => 'consent text',
            'policy_hash' => hash('sha256', 'consent text'), 'capture_ip_hash' => hash('sha256', 'ip'),
            'granted' => true, 'granted_at' => now(), 'capture_method' => 'web',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('application_events')->insert([
            'application_id' => $applicationId, 'actor_user_id' => $candidate->id,
            'event_type' => 'application.submitted', 'note' => 'Candidate personal note',
            'metadata' => json_encode(['email' => $candidate->email]),
            'created_at' => now(),
        ]);

        DB::table('application_scorecards')->insert([
            'application_id' => $applicationId,
            'score' => 87,
            'breakdown' => json_encode([['criterion' => 'French fluency', 'evidence' => 'Candidate-specific result']]),
            'algorithm_version' => 'rules-v1',
            'calculated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('application_language_reviews')->insert([
            'application_id' => $applicationId,
            'company_id' => $company->id,
            'reviewed_by_user_id' => $owner->id,
            'fluency_score' => 5,
            'pronunciation_score' => 4,
            'vocabulary_score' => 5,
            'grammar_score' => 4,
            'comprehension_score' => 5,
            'english_level' => 'C1',
            'native_level' => 'C2',
            'evidence_notes' => 'Candidate-specific language assessment',
            'reviewed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($candidate)->delete(route('account.destroy'), [
            'current_password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $candidate->id]);
        $this->assertDatabaseHas('applications', ['id' => $applicationId, 'candidate_profile_id' => null, 'status' => 'under_review']);
        $this->assertDatabaseMissing('candidate_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('candidate_identities', ['candidate_profile_id' => $profile->id]);
        $this->assertDatabaseMissing('candidate_documents', ['id' => $documentId]);
        $this->assertDatabaseMissing('candidate_cv_publications', ['candidate_document_id' => $documentId]);
        $this->assertDatabaseMissing('candidate_cv_access_grants', ['application_id' => $applicationId]);
        $this->assertDatabaseHas('application_events', [
            'application_id' => $applicationId, 'actor_user_id' => null, 'note' => null, 'metadata' => null,
        ]);
        $this->assertDatabaseHas('application_scorecards', [
            'application_id' => $applicationId,
            'score' => null,
        ]);
        $breakdown = DB::table('application_scorecards')
            ->where('application_id', $applicationId)
            ->value('breakdown');
        $this->assertSame([], json_decode($breakdown, true, 512, JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('application_language_reviews', [
            'application_id' => $applicationId,
            'fluency_score' => null,
            'pronunciation_score' => null,
            'vocabulary_score' => null,
            'grammar_score' => null,
            'comprehension_score' => null,
            'english_level' => null,
            'native_level' => null,
            'evidence_notes' => null,
        ]);
        $this->assertDatabaseHas('privacy_consents', [
            'candidate_profile_id' => null, 'capture_ip_hash' => null, 'policy_text' => null,
        ]);
        $this->assertDatabaseHas('account_deletion_records', ['user_id' => null, 'account_type' => 'candidate', 'status' => 'completed']);
        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertMissing($anonymized);
        foreach ($audioPaths as $audioPath) {
            Storage::disk('local')->assertMissing($audioPath);
        }
        Storage::disk('public')->assertMissing($legacyPublicPath);
    }

    public function test_company_ownership_transfer_requires_successor_email_confirmation_before_deletion(): void
    {
        Mail::fake();

        $owner = $this->user('Owner', 'owner-delete@example.test');
        $successor = $this->user('Successor', 'successor@example.test');
        $successor->update(['preferred_locale' => 'de']);
        $company = Company::create([
            'name' => 'Transfer Co', 'slug' => 'transfer-co',
            'status' => 'verified', 'created_by' => $owner->id,
        ]);
        $ownerMember = CompanyMember::create([
            'company_id' => $company->id, 'user_id' => $owner->id,
            'role' => 'owner', 'status' => 'active',
        ]);
        CompanyMember::create([
            'company_id' => $company->id, 'user_id' => $successor->id,
            'role' => 'admin', 'status' => 'active',
        ]);
        $offerId = DB::table('job_offers')->insertGetId([
            'company_id' => $company->id, 'created_by' => $owner->id,
            'title' => 'Recruiter', 'slug' => 'recruiter',
            'description' => 'Role', 'status' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('account.company.transfer', $company->id), [
            'successor_user_id' => $successor->id, 'current_password' => 'password',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('companies', ['id' => $company->id, 'created_by' => $owner->id]);
        $this->assertDatabaseHas('company_members', ['id' => $ownerMember->id, 'role' => 'owner']);
        $this->assertDatabaseHas('company_members', ['company_id' => $company->id, 'user_id' => $successor->id, 'role' => 'admin']);
        $transferRequest = DB::table('company_ownership_transfer_requests')
            ->where('company_id', $company->id)->first();
        $this->assertNotNull($transferRequest);
        $this->assertSame($owner->id, (int) $transferRequest->from_user_id);
        $this->assertSame($successor->id, (int) $transferRequest->to_user_id);

        $this->assertDatabaseHas('job_offers', ['id' => $offerId, 'created_by' => $owner->id]);
        $this->actingAs($owner)->delete(route('account.destroy'), [
            'current_password' => 'password',
        ])->assertStatus(409);

        $sentMail = Mail::sent(CompanyOwnershipTransferRequested::class);
        $this->assertCount(1, $sentMail);
        $this->assertSame('de', $sentMail->first()->recipientLocale);
        $this->assertSame('Bestätigung der Unternehmensübertragung - Transfer Co', $sentMail->first()->envelope()->subject);
        $confirmationUrl = $sentMail->first()->confirmationUrl;

        $this->actingAs($successor)->get($confirmationUrl)
            ->assertOk()
            ->assertSee('J’accepte de devenir propriétaire');

        // Opening an email link must never perform the ownership change by itself.
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'created_by' => $owner->id]);

        $this->actingAs($successor)->post($confirmationUrl)
            ->assertRedirect(route('account.deletion.show'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('companies', ['id' => $company->id, 'created_by' => $successor->id]);
        $this->assertDatabaseHas('company_members', ['id' => $ownerMember->id, 'role' => 'admin']);
        $this->assertDatabaseHas('company_members', ['company_id' => $company->id, 'user_id' => $successor->id, 'role' => 'owner']);
        $this->assertDatabaseHas('job_offers', ['id' => $offerId, 'created_by' => $successor->id]);
        // The one-time token and temporary previous-owner linkage are erased after acceptance.
        $this->assertDatabaseMissing('company_ownership_transfer_requests', ['id' => $transferRequest->id]);

        $this->actingAs($owner)->delete(route('account.destroy'), [
            'current_password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertDatabaseHas('users', ['id' => $owner->id, 'status' => 'deleted']);
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'created_by' => $successor->id]);
    }

    public function test_owner_can_close_company_without_other_members_after_subscription_is_inactive(): void
    {
        $owner = $this->user('Owner', 'owner-close@example.test');
        $company = Company::create([
            'name' => 'Closing Co', 'slug' => 'closing-co',
            'status' => 'verified', 'created_by' => $owner->id,
        ]);
        CompanyMember::create([
            'company_id' => $company->id, 'user_id' => $owner->id,
            'role' => 'owner', 'status' => 'active',
        ]);

        $this->actingAs($owner)->post(route('account.company.close', $company->id), ['current_password' => 'password'])->assertRedirect();
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'status' => 'closed', 'created_by' => $owner->id]);

        $this->actingAs($owner)->delete(route('account.destroy'), [
            'current_password' => 'password',
        ])->assertRedirect(route('home'));
        $this->assertDatabaseHas('users', ['id' => $owner->id, 'status' => 'deleted']);
    }

    public function test_unverified_authenticated_candidate_can_delete_their_account(): void
    {
        $candidate = $this->user('Unverified Candidate', 'unverified-delete@example.test', 'candidate');
        $candidate->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($candidate)->delete(route('account.destroy'), [
            'current_password' => 'password',
        ])->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $candidate->id]);
    }

    public function test_account_deletion_requires_the_current_password(): void
    {
        $candidate = $this->user('Candidate', 'wrong-password@example.test', 'candidate');

        $this->actingAs($candidate)->delete(route('account.destroy'), [
            'current_password' => 'incorrect',
        ])->assertSessionHasErrors('current_password');

        $this->assertDatabaseHas('users', ['id' => $candidate->id, 'status' => 'active']);
    }

    public function test_company_cannot_be_closed_while_stripe_subscription_is_active(): void
    {
        $owner = $this->user('Billing Owner', 'billing-owner@example.test');
        $company = Company::create([
            'name' => 'Paid Company', 'slug' => 'paid-company',
            'status' => 'verified', 'created_by' => $owner->id,
        ]);
        CompanyMember::create([
            'company_id' => $company->id, 'user_id' => $owner->id,
            'role' => 'owner', 'status' => 'active',
        ]);
        DB::table('company_subscriptions')->insert([
            'company_id' => $company->id,
            'plan' => 'growth',
            'status' => 'active',
            'stripe_subscription_id' => 'sub_active_test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('account.company.close', $company->id), [
            'current_password' => 'password',
        ])->assertStatus(409);

        $this->assertDatabaseHas('companies', ['id' => $company->id, 'status' => 'verified']);
    }

    public function test_pending_file_cleanup_is_retried_and_completed(): void
    {
        Storage::fake('local');
        $path = 'candidate-cvs/legacy/retry.pdf';
        Storage::disk('local')->put($path, 'private cv');

        $recordId = DB::table('account_deletion_records')->insertGetId([
            'user_id' => null,
            'account_type' => 'candidate',
            'status' => 'pending',
            'file_paths' => json_encode([['disk' => 'local', 'path' => $path]]),
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $completed = app(\App\Services\AccountDeletionService::class)->retryPending();

        $this->assertSame(1, $completed);
        $this->assertDatabaseHas('account_deletion_records', [
            'id' => $recordId, 'status' => 'completed', 'file_paths' => null,
        ]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_fresh_processing_file_cleanup_lease_is_not_claimed_by_another_worker(): void
    {
        Storage::fake('local');
        $path = 'candidate-cvs/legacy/fresh-lease.pdf';
        Storage::disk('local')->put($path, 'private cv');

        $recordId = DB::table('account_deletion_records')->insertGetId([
            'user_id' => null,
            'account_type' => 'candidate',
            'status' => 'processing',
            'file_paths' => json_encode([['disk' => 'local', 'path' => $path]]),
            'processing_token' => (string) \Illuminate\Support\Str::uuid(),
            'processing_started_at' => now(),
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $completed = app(\App\Services\AccountDeletionService::class)->retryPending();

        $this->assertSame(0, $completed);
        $this->assertDatabaseHas('account_deletion_records', [
            'id' => $recordId, 'status' => 'processing',
        ]);
        Storage::disk('local')->assertExists($path);
    }

    public function test_stale_processing_file_cleanup_is_reclaimed_and_completed(): void
    {
        Storage::fake('local');
        $path = 'candidate-cvs/legacy/stale-retry.pdf';
        Storage::disk('local')->put($path, 'private cv');

        $recordId = DB::table('account_deletion_records')->insertGetId([
            'user_id' => null,
            'account_type' => 'candidate',
            'status' => 'processing',
            'file_paths' => json_encode([['disk' => 'local', 'path' => $path]]),
            'processing_token' => (string) \Illuminate\Support\Str::uuid(),
            'processing_started_at' => now()->subHours(2),
            'requested_at' => now()->subHours(2),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        $completed = app(\App\Services\AccountDeletionService::class)->retryPending();

        $this->assertSame(1, $completed);
        $this->assertDatabaseHas('account_deletion_records', [
            'id' => $recordId,
            'status' => 'completed',
            'file_paths' => null,
            'processing_token' => null,
            'processing_started_at' => null,
        ]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_account_cleanup_does_not_follow_symlinks_outside_private_storage(): void
    {
        $root = storage_path('app/linktence-delete-private-root');
        $outside = storage_path('app/linktence-delete-outside.txt');
        if (!is_dir($root)) mkdir($root, 0700, true);
        file_put_contents($outside, 'must not be deleted');
        $link = $root . DIRECTORY_SEPARATOR . 'linked-secret.txt';

        if (!@symlink($outside, $link)) {
            @unlink($outside);
            @rmdir($root);
            $this->markTestSkipped('Symlinks are unavailable in this test environment.');
        }

        config(['filesystems.disks.cleanup_symlink_test' => [
            'driver' => 'local',
            'root' => $root,
            'serve' => false,
            'throw' => false,
        ]]);

        $recordId = DB::table('account_deletion_records')->insertGetId([
            'user_id' => null,
            'account_type' => 'candidate',
            'status' => 'pending',
            'file_paths' => json_encode([['disk' => 'cleanup_symlink_test', 'path' => 'linked-secret.txt']]),
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $completed = app(\App\Services\AccountDeletionService::class)->retryPending();
            $this->assertSame(0, $completed);
            $this->assertDatabaseHas('account_deletion_records', ['id' => $recordId, 'status' => 'pending']);
            $this->assertFileExists($outside);
            $this->assertSame('must not be deleted', file_get_contents($outside));
        } finally {
            @unlink($link);
            @unlink($outside);
            @rmdir($root);
        }
    }

    public function test_remote_storage_reference_stays_pending_for_manual_or_adapter_cleanup(): void
    {
        config(['filesystems.disks.remote-test' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'eu-central-1',
            'bucket' => 'test-bucket',
        ]]);

        $recordId = DB::table('account_deletion_records')->insertGetId([
            'user_id' => null,
            'account_type' => 'candidate',
            'status' => 'pending',
            'file_paths' => json_encode([['disk' => 'remote-test', 'path' => 'private/cv.pdf']]),
            'requested_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $completed = app(\App\Services\AccountDeletionService::class)->retryPending();

        $this->assertSame(0, $completed);
        $this->assertDatabaseHas('account_deletion_records', [
            'id' => $recordId,
            'status' => 'pending',
        ]);
        $this->assertStringContainsString('non local', (string) DB::table('account_deletion_records')
            ->where('id', $recordId)->value('failure_details'));
    }

    public function test_deleted_recruiter_cannot_authenticate(): void
    {
        $owner = $this->user('Deleted Recruiter', 'deleted-recruiter@example.test');
        $owner->forceFill([
            'status' => 'deleted',
            'email' => 'deleted+' . $owner->id . '@deleted.linktence.invalid',
        ])->save();

        $this->post(route('login.store'), [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }


    public function test_detached_consent_evidence_is_purged_only_after_configured_retention_period(): void
    {
        $recordId = DB::table('privacy_consents')->insertGetId([
            'candidate_profile_id' => null,
            'purpose' => 'original_cv_sharing_after_recruiter_interest',
            'policy_version' => '2.1',
            'policy_text' => null,
            'policy_hash' => hash('sha256', 'policy'),
            'capture_ip_hash' => null,
            'granted' => true,
            'granted_at' => now()->subYears(2),
            'capture_method' => 'web',
            'created_at' => now()->subYears(2),
            'updated_at' => now()->subYears(2),
        ]);

        config([
            'talentmatch.consent_evidence_retention_days' => 365,
            'talentmatch.consent_evidence_purge_enabled' => false,
        ]);
        $this->artisan('linktence:purge-detached-consents')->assertExitCode(1);
        $this->assertDatabaseHas('privacy_consents', ['id' => $recordId]);

        config(['talentmatch.consent_evidence_retention_days' => 30]);
        $this->artisan('linktence:purge-detached-consents')->assertExitCode(1);
        $this->assertDatabaseHas('privacy_consents', ['id' => $recordId]);

        config(['talentmatch.consent_evidence_purge_enabled' => true]);
        $this->artisan('linktence:purge-detached-consents')->assertExitCode(0);
        $this->assertDatabaseMissing('privacy_consents', ['id' => $recordId]);
    }

}
