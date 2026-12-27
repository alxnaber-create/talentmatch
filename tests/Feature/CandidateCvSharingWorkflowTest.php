<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateDocument;
use App\Models\CandidateLanguageAssessment;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\JobOffer;
use App\Models\PrivacyConsent;
use App\Models\User;
use App\Notifications\OriginalCvSharedNotification;
use App\Services\CvSharingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CandidateCvSharingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(bool $consent = true): array
    {
        Storage::fake('local');
        config(['talentmatch.private_cv_disk' => 'local']);

        $owner = User::create(['name' => 'Owner', 'email' => 'owner-cv@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $company = Company::create(['name' => 'Verified Co', 'slug' => 'verified-co', 'status' => 'verified', 'created_by' => $owner->id]);
        $recruiter = User::create(['name' => 'Recruiter', 'email' => 'recruiter-cv@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'status' => 'active']);

        $candidateUser = User::create(['name' => 'Candidate', 'email' => 'candidate-cv@example.test', 'password' => 'password', 'account_type' => 'candidate', 'email_verified_at' => now()]);
        $profile = CandidateProfile::create(['user_id' => $candidateUser->id, 'public_id' => 'FR123456', 'native_language' => 'fr', 'visibility' => 'private']);
        $offer = JobOffer::create([
            'company_id' => $company->id, 'created_by' => $owner->id, 'title' => 'Support', 'slug' => 'support-cv',
            'description' => 'Support role', 'status' => 'published',
        ]);
        $application = Application::create([
            'job_offer_id' => $offer->id, 'candidate_profile_id' => $profile->id,
            'status' => 'submitted', 'submitted_at' => now(),
        ]);
        $path = 'candidate-cvs/' . $profile->id . '/cv.docx';
        Storage::disk('local')->put($path, 'private cv bytes');
        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id, 'document_type' => 'cv', 'original_disk' => 'local',
            'original_path' => $path, 'original_filename' => 'cv.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 15, 'sha256' => hash('sha256', 'private cv bytes'), 'processing_status' => 'review_required',
        ]);

        if ($consent) {
            PrivacyConsent::create([
                'candidate_profile_id' => $profile->id,
                'purpose' => CvSharingService::PURPOSE,
                'policy_version' => PrivacyConsent::CV_SHARING_POLICY_VERSION,
                'policy_text' => PrivacyConsent::CV_SHARING_POLICY_TEXT,
                'policy_hash' => PrivacyConsent::currentPolicyHash(),
                'granted' => true,
                'granted_at' => now(),
                'capture_method' => 'web',
            ]);
        }

        return [$company, $recruiter, $profile, $application, $document];
    }

    public function test_interest_without_explicit_consent_never_creates_a_cv_grant(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(false);

        $granted = app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->assertFalse($granted);
        $this->assertDatabaseHas('recruiter_interests', ['application_id' => $application->id, 'company_id' => $company->id]);
        $this->assertDatabaseMissing('candidate_cv_access_grants', ['application_id' => $application->id]);
        $this->assertDatabaseMissing('candidate_notifications', ['candidate_profile_id' => $profile->id, 'type' => 'original_cv_shared']);
    }

    public function test_interest_with_consent_creates_company_application_scoped_seven_day_grant_and_notification(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);

        $granted = app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->assertTrue($granted);
        $this->assertDatabaseHas('candidate_cv_access_grants', [
            'application_id' => $application->id,
            'company_id' => $company->id,
            'candidate_profile_id' => $profile->id,
            'revoked_at' => null,
        ]);
        $grant = \Illuminate\Support\Facades\DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->first();
        $this->assertEquals(now()->addDays(7)->timestamp, strtotime($grant->expires_at));
        $this->assertDatabaseHas('candidate_notifications', ['candidate_profile_id' => $profile->id, 'type' => 'original_cv_shared']);
        Notification::assertSentOnDemand(OriginalCvSharedNotification::class, function ($notification, $channels, $notifiable) use ($profile) {
            return in_array('mail', $channels, true) && $notifiable->routes['mail'] === $profile->user->email;
        });
    }

    public function test_repeated_interest_does_not_duplicate_active_grant_or_notification(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $service = app(CvSharingService::class);

        $service->registerInterest($application, $company->id, $recruiter->id);
        $service->registerInterest($application, $company->id, $recruiter->id);

        $this->assertDatabaseCount('candidate_cv_access_grants', 1);
        $this->assertDatabaseCount('candidate_notifications', 1);
        $this->assertDatabaseCount('recruiter_interests', 1);
        Notification::assertSentOnDemandTimes(OriginalCvSharedNotification::class, 1);
    }

    public function test_grant_expires_after_seven_days(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->travel(8)->days();
        $response = $this->actingAs($recruiter)->get(route('recruiter.applications.cv-original', $application->id));

        $response->assertForbidden();
    }

    public function test_original_cv_grant_must_match_the_application_candidate_profile(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $otherUser = User::create([
            'name' => 'Other Candidate',
            'email' => 'other-candidate-grant@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
        ]);
        $otherProfile = CandidateProfile::create([
            'user_id' => $otherUser->id,
            'public_id' => 'FR654321',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        DB::table('candidate_cv_access_grants')
            ->where('application_id', $application->id)
            ->update(['candidate_profile_id' => $otherProfile->id]);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertForbidden();
    }

    public function test_recruiter_cannot_register_interest_in_a_withdrawn_application(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $application->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);

        $this->actingAs($recruiter)
            ->post(route('recruiter.applications.interest', $application->id))
            ->assertNotFound();

        $this->assertDatabaseMissing('recruiter_interests', ['application_id' => $application->id]);
    }

    public function test_recruiter_cannot_download_original_cv_for_a_withdrawn_application(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);
        $application->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertNotFound();
    }

    public function test_withdrawing_consent_revokes_active_grants_and_blocks_download(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $service = app(CvSharingService::class);
        $service->registerInterest($application, $company->id, $recruiter->id);

        $service->withdrawConsent($profile->id, $profile->user_id);

        $this->assertDatabaseHas('candidate_cv_access_grants', [
            'application_id' => $application->id,
            'company_id' => $company->id,
        ]);
        $grant = \Illuminate\Support\Facades\DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->first();
        $this->assertNotNull($grant->revoked_at);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertForbidden();
    }

    public function test_withdrawing_application_revokes_its_original_cv_grant(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->actingAs($profile->user)
            ->post(route('candidate.applications.withdraw', $application->id))
            ->assertRedirect();

        $grant = \Illuminate\Support\Facades\DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->first();
        $this->assertNotNull($grant->revoked_at);
        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertNotFound();
    }

    public function test_anonymized_cv_is_downloadable_only_when_published_for_that_exact_application(): void
    {
        [$company, $recruiter, $profile, $application, $document] = $this->fixture(true);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv', $application->id))
            ->assertNotFound();

        DB::table('candidate_cv_publications')->insert([
            'application_id' => $application->id,
            'candidate_document_id' => $document->id,
            'company_id' => $company->id,
            'published_by_user_id' => $recruiter->id,
            'published_at' => now(),
            'publication_reason' => 'Manual identity and document review completed.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $document->processing_status = 'approved';
        $document->anonymized_disk = 'local';
        $document->anonymized_path = 'candidate-cvs/' . $profile->id . '/anonymized.docx';
        $document->save();
        Storage::disk('local')->put($document->anonymized_path, 'approved anonymized content');

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv', $application->id))
            ->assertOk()
            ->assertDownload('CV-anonymise-' . $profile->id . '.docx');
    }

    public function test_anonymized_cv_publication_does_not_grant_access_to_another_company_application(): void
    {
        [$company, $recruiter, $profile, $application, $document] = $this->fixture(true);
        $otherOwner = User::create(['name' => 'Other Owner', 'email' => 'other-owner@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $otherCompany = Company::create(['name' => 'Other Co', 'slug' => 'other-co', 'status' => 'verified', 'created_by' => $otherOwner->id]);
        $otherOffer = JobOffer::create(['company_id' => $otherCompany->id, 'created_by' => $otherOwner->id, 'title' => 'Other role', 'slug' => 'other-role', 'description' => 'Other role', 'status' => 'published']);
        $otherApplication = Application::create(['job_offer_id' => $otherOffer->id, 'candidate_profile_id' => $profile->id, 'status' => 'submitted', 'submitted_at' => now()]);

        DB::table('candidate_cv_publications')->insert([
            'application_id' => $application->id,
            'candidate_document_id' => $document->id,
            'company_id' => $company->id,
            'published_by_user_id' => $recruiter->id,
            'published_at' => now(),
            'publication_reason' => 'Manual review completed for this application.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv', $otherApplication->id))
            ->assertNotFound();
    }
    public function test_language_audio_is_only_available_to_the_company_with_the_active_application(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $path = 'candidate-assessments/' . $profile->id . '/english_intro/audio.webm';
        Storage::disk('local')->put($path, 'private audio bytes');
        CandidateLanguageAssessment::create([
            'candidate_profile_id' => $profile->id,
            'native_language' => 'fr',
            'audio_paths' => ['english_intro' => $path],
            'status' => 'audio_submitted',
        ]);

        $this->actingAs($recruiter)
            ->get(route('recruiter.assessments.audio', [$application->id, 'english_intro']))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $outsider = User::create(['name' => 'Outsider', 'email' => 'audio-outsider@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        $this->actingAs($outsider)
            ->get(route('recruiter.assessments.audio', [$application->id, 'english_intro']))
            ->assertForbidden();
    }

    public function test_recruiter_can_save_human_language_review_only_for_its_own_application(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $payload = [
            'fluency_score' => 4, 'pronunciation_score' => 3,
            'vocabulary_score' => 4, 'grammar_score' => 4,
            'comprehension_score' => 5, 'english_level' => 'B2',
            'native_level' => 'C1', 'evidence_notes' => 'Réponses structurées et compréhensibles.',
        ];

        $this->actingAs($recruiter)
            ->post(route('recruiter.assessments.review', $application->id), $payload)
            ->assertRedirect(route('recruiter.applications.scorecard', $application->id));

        $this->assertDatabaseHas('application_language_reviews', [
            'application_id' => $application->id,
            'company_id' => $company->id,
            'reviewed_by_user_id' => $recruiter->id,
            'fluency_score' => 4,
            'comprehension_score' => 5,
            'english_level' => 'B2',
        ]);

        $outsider = User::create(['name' => 'Outsider', 'email' => 'review-outsider@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        $this->actingAs($outsider)
            ->post(route('recruiter.assessments.review', $application->id), $payload)
            ->assertForbidden();
    }

    public function test_legacy_consent_version_does_not_authorize_new_cv_sharing(): void
    {
        [$company, $recruiter, $profile, $application] = $this->fixture(false);

        PrivacyConsent::create([
            'candidate_profile_id' => $profile->id,
            'purpose' => CvSharingService::PURPOSE,
            'policy_version' => '1.0',
            'granted' => true,
            'granted_at' => now(),
            'capture_method' => 'web',
        ]);

        $granted = app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->assertFalse($granted);
        $this->assertDatabaseMissing('candidate_cv_access_grants', ['application_id' => $application->id]);
    }

    public function test_candidate_can_explicitly_accept_current_consent_after_registration(): void
    {
        [$company, $recruiter, $profile] = $this->fixture(false);

        $this->actingAs($profile->user)
            ->post(route('candidate.privacy.grant-cv-sharing'), ['cv_sharing_consent' => '1'])
            ->assertRedirect(route('candidate.dashboard'));

        $this->assertDatabaseHas('privacy_consents', [
            'candidate_profile_id' => $profile->id,
            'purpose' => CvSharingService::PURPOSE,
            'policy_version' => PrivacyConsent::CV_SHARING_POLICY_VERSION,
            'policy_text' => PrivacyConsent::CV_SHARING_POLICY_TEXT,
            'policy_hash' => PrivacyConsent::currentPolicyHash(),
            'granted' => true,
        ]);
        $consent = PrivacyConsent::query()->where('candidate_profile_id', $profile->id)->firstOrFail();
        $this->assertNotNull($consent->capture_ip_hash);
        $this->assertSame(64, strlen($consent->capture_ip_hash));
    }

    public function test_registration_stores_the_exact_versioned_consent_only_when_opted_in(): void
    {
        Notification::fake();

        $this->post(route('register.candidate.store'), [
            'first_name' => 'Alex',
            'last_name' => 'Martin',
            'email' => 'consent-registration@example.test',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'native_language' => 'fr',
            'preferred_locale' => 'fr',
            'cv_sharing_consent' => '1',
        ])->assertRedirect(route('verification.notice'));

        $profile = CandidateProfile::query()->whereHas('user', fn ($query) => $query->where('email', 'consent-registration@example.test'))->firstOrFail();
        $this->assertDatabaseHas('privacy_consents', [
            'candidate_profile_id' => $profile->id,
            'policy_version' => PrivacyConsent::CV_SHARING_POLICY_VERSION,
            'policy_text' => PrivacyConsent::CV_SHARING_POLICY_TEXT,
            'policy_hash' => PrivacyConsent::currentPolicyHash(),
            'granted' => true,
        ]);
        $consent = PrivacyConsent::query()->where('candidate_profile_id', $profile->id)->firstOrFail();
        $this->assertSame(hash_hmac('sha256', '127.0.0.1', (string) config('app.key')), $consent->capture_ip_hash);
    }

    public function test_registration_does_not_create_cv_consent_when_optional_checkbox_is_not_checked(): void
    {
        Notification::fake();

        $this->post(route('register.candidate.store'), [
            'first_name' => 'Alex',
            'last_name' => 'Martin',
            'email' => 'no-consent-registration@example.test',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'native_language' => 'fr',
            'preferred_locale' => 'fr',
        ])->assertRedirect(route('verification.notice'));

        $profile = CandidateProfile::query()->whereHas('user', fn ($query) => $query->where('email', 'no-consent-registration@example.test'))->firstOrFail();
        $this->assertDatabaseMissing('privacy_consents', [
            'candidate_profile_id' => $profile->id,
            'purpose' => CvSharingService::PURPOSE,
        ]);
    }


    public function test_original_cv_sharing_notification_uses_candidate_preferred_locale(): void
    {
        Notification::fake();
        [$company, $recruiter, $profile, $application] = $this->fixture(true);
        $profile->user->update(['preferred_locale' => 'de']);

        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        Notification::assertSentOnDemand(OriginalCvSharedNotification::class, function ($notification, $channels) {
            return in_array('mail', $channels, true) && $notification->recipientLocale === 'de';
        });
        $this->assertDatabaseHas('candidate_notifications', [
            'candidate_profile_id' => $profile->id,
            'type' => 'original_cv_shared',
            'title' => 'Ihr Original-Lebenslauf wurde freigegeben',
        ]);
    }

}
