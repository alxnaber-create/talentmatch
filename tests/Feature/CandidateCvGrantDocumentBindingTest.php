<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateDocument;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\JobOffer;
use App\Models\PrivacyConsent;
use App\Models\User;
use App\Services\CvSharingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CandidateCvGrantDocumentBindingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Storage::fake('local');
        config(['talentmatch.private_cv_disk' => 'local']);

        $owner = User::create(['name' => 'Owner', 'email' => 'grant-owner@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $company = Company::create(['name' => 'Grant Co', 'slug' => 'grant-co', 'status' => 'verified', 'created_by' => $owner->id]);
        $recruiter = User::create(['name' => 'Recruiter', 'email' => 'grant-recruiter@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'status' => 'active']);

        $candidate = User::create(['name' => 'Candidate', 'email' => 'grant-candidate@example.test', 'password' => 'password', 'account_type' => 'candidate']);
        $candidate->forceFill(['email_verified_at' => now()])->save();
        $profile = CandidateProfile::create(['user_id' => $candidate->id, 'public_id' => 'GRANT123', 'native_language' => 'fr', 'visibility' => 'private']);
        $offer = JobOffer::create([
            'company_id' => $company->id, 'created_by' => $owner->id, 'title' => 'Support', 'slug' => 'grant-support',
            'description' => 'Support role', 'status' => 'published',
        ]);
        $application = Application::create([
            'job_offer_id' => $offer->id, 'candidate_profile_id' => $profile->id,
            'status' => 'submitted', 'submitted_at' => now(),
        ]);

        $path = 'candidate-cvs/' . $profile->id . '/first-cv.docx';
        Storage::disk('local')->put($path, 'first cv');
        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id, 'document_type' => 'cv', 'original_disk' => 'local',
            'original_path' => $path, 'original_filename' => 'first-cv.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 8, 'sha256' => hash('sha256', 'first cv'), 'processing_status' => 'review_required',
        ]);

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

        return [$candidate, $company, $recruiter, $profile, $application, $document];
    }

    public function test_grant_records_and_downloads_only_the_exact_document_that_was_shared(): void
    {
        [$candidate, $company, $recruiter, $profile, $application, $document] = $this->fixture();

        $this->assertTrue(app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id));

        $grant = DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->first();
        $this->assertSame($document->id, (int) $grant->candidate_document_id);

        $newPath = 'candidate-cvs/' . $profile->id . '/later-cv.docx';
        Storage::disk('local')->put($newPath, 'later cv');
        CandidateDocument::create([
            'candidate_profile_id' => $profile->id, 'document_type' => 'cv', 'original_disk' => 'local',
            'original_path' => $newPath, 'original_filename' => 'later-cv.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 8, 'sha256' => hash('sha256', 'later cv'), 'processing_status' => 'review_required',
        ]);

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertOk()
            ->assertDownload('CV-original-' . $profile->id . '.docx');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'recruiter.original_cv_downloaded',
            'subject_type' => 'candidate_document',
            'subject_id' => $document->id,
        ]);
    }

    public function test_uploading_a_replacement_cv_revokes_grants_for_the_previous_document(): void
    {
        [$candidate, $company, $recruiter, $profile, $application, $document] = $this->fixture();
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->actingAs($candidate)
            ->post(route('candidate.documents.store'), [
                'cv' => UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('candidate.documents.index'));

        $this->assertDatabaseHas('candidate_cv_access_grants', [
            'application_id' => $application->id,
            'candidate_document_id' => $document->id,
        ]);
        $this->assertNotNull(DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->value('revoked_at'));

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertForbidden();
    }

    public function test_deleting_a_cv_revokes_its_grants_before_removing_the_document(): void
    {
        [$candidate, $company, $recruiter, $profile, $application, $document] = $this->fixture();
        app(CvSharingService::class)->registerInterest($application, $company->id, $recruiter->id);

        $this->actingAs($candidate)
            ->delete(route('candidate.documents.destroy', $document->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('candidate_documents', ['id' => $document->id]);
        $this->assertNotNull(DB::table('candidate_cv_access_grants')->where('application_id', $application->id)->value('revoked_at'));

        $this->actingAs($recruiter)
            ->get(route('recruiter.applications.cv-original', $application->id))
            ->assertForbidden();
    }
}
