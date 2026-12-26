<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecruiterTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function recruiterFor(Company $company): User
    {
        $user = User::create([
            'name' => 'Recruiter',
            'email' => 'recruiter-' . $company->id . '@example.test',
            'password' => 'password',
            'account_type' => 'recruiter',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        CompanyMember::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'recruiter',
            'status' => 'active',
        ]);

        return $user;
    }

    private function company(User $owner, string $name): Company
    {
        return Company::create([
            'name' => $name,
            'slug' => str($name)->slug() . '-' . uniqid(),
            'status' => 'verified',
            'created_by' => $owner->id,
        ]);
    }

    private function offer(Company $company, User $creator): JobOffer
    {
        return JobOffer::create([
            'company_id' => $company->id,
            'created_by' => $creator->id,
            'title' => 'Support specialist',
            'slug' => 'support-' . uniqid(),
            'description' => 'Customer support role',
            'status' => 'published',
        ]);
    }

    public function test_recruiter_cannot_view_another_company_applications(): void
    {
        $ownerA = User::create(['name' => 'Owner A', 'email' => 'a@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $ownerB = User::create(['name' => 'Owner B', 'email' => 'b@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $companyA = $this->company($ownerA, 'Company A');
        $companyB = $this->company($ownerB, 'Company B');
        $recruiter = $this->recruiterFor($companyA);
        $candidateUser = User::create(['name' => 'Candidate', 'email' => 'candidate@example.test', 'password' => 'password', 'account_type' => 'candidate']);
        $candidate = CandidateProfile::create([
            'user_id' => $candidateUser->id,
            'public_id' => 'FR123456',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);
        $foreignOffer = $this->offer($companyB, $ownerB);
        Application::create([
            'job_offer_id' => $foreignOffer->id,
            'candidate_profile_id' => $candidate->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($recruiter)->get(route('recruiter.applications.index'));

        $response->assertOk();
        $response->assertDontSee('FR123456');
    }

    public function test_recruiter_cannot_download_cv_for_another_company_application(): void
    {
        Storage::fake('local');
        $ownerA = User::create(['name' => 'Owner A', 'email' => 'a2@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $ownerB = User::create(['name' => 'Owner B', 'email' => 'b2@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $companyA = $this->company($ownerA, 'Company A');
        $companyB = $this->company($ownerB, 'Company B');
        $recruiter = $this->recruiterFor($companyA);
        $candidateUser = User::create(['name' => 'Candidate', 'email' => 'candidate2@example.test', 'password' => 'password', 'account_type' => 'candidate']);
        $candidate = CandidateProfile::create([
            'user_id' => $candidateUser->id,
            'public_id' => 'FR654321',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);
        $foreignOffer = $this->offer($companyB, $ownerB);
        $application = Application::create([
            'job_offer_id' => $foreignOffer->id,
            'candidate_profile_id' => $candidate->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($recruiter)->get(route('recruiter.applications.cv', $application->id));

        $response->assertNotFound();
    }

    public function test_recruiter_with_multiple_verified_companies_is_denied_until_company_selection_exists(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $companyA = $this->company($owner, 'Company A');
        $companyB = $this->company($owner, 'Company B');
        $recruiter = $this->recruiterFor($companyA);
        CompanyMember::create([
            'company_id' => $companyB->id,
            'user_id' => $recruiter->id,
            'role' => 'recruiter',
            'status' => 'active',
        ]);

        $response = $this->actingAs($recruiter)->get(route('recruiter.applications.index'));

        $response->assertForbidden();
    }

    private function candidateWithCv(string $suffix = 'cv'): array
    {
        $user = User::create([
            'name' => 'Candidate ' . $suffix,
            'email' => $suffix . '@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'email_verified_at' => now(),
        ]);
        $profile = CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => 'FR' . str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);
        $path = 'candidate-cvs/' . $profile->id . '/original.docx';
        Storage::disk('local')->put($path, 'private original CV');
        $document = \App\Models\CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'local',
            'original_path' => $path,
            'original_filename' => 'original.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => strlen('private original CV'),
            'sha256' => hash('sha256', 'private original CV'),
            'processing_status' => 'review_required',
        ]);

        return [$user, $profile, $document, $path];
    }

    public function test_candidate_can_download_only_their_own_private_original_cv(): void
    {
        Storage::fake('local');
        [$owner, , $document] = $this->candidateWithCv('cv-owner');
        [$other] = $this->candidateWithCv('cv-other');

        $this->actingAs($owner)
            ->get(route('candidate.documents.download', $document->id))
            ->assertOk()
            ->assertDownload('original.docx');

        $this->actingAs($other)
            ->get(route('candidate.documents.download', $document->id))
            ->assertNotFound();
    }

    public function test_candidate_can_delete_only_their_own_cv_and_file_is_removed(): void
    {
        Storage::fake('local');
        [$owner, , $document, $path] = $this->candidateWithCv('cv-delete-owner');
        [$other] = $this->candidateWithCv('cv-delete-other');

        $this->actingAs($other)
            ->delete(route('candidate.documents.destroy', $document->id))
            ->assertNotFound();

        $this->assertDatabaseHas('candidate_documents', ['id' => $document->id]);
        Storage::disk('local')->assertExists($path);

        $this->actingAs($owner)
            ->delete(route('candidate.documents.destroy', $document->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('candidate_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_recruiter_cannot_use_candidate_original_cv_endpoint(): void
    {
        Storage::fake('local');
        [$candidate, , $document] = $this->candidateWithCv('cv-private-endpoint');
        $owner = User::create([
            'name' => 'Company owner',
            'email' => 'cv-company-owner@example.test',
            'password' => 'password',
            'account_type' => 'admin',
        ]);
        $company = $this->company($owner, 'CV Private Company');
        $recruiter = $this->recruiterFor($company);

        $this->actingAs($recruiter)
            ->get(route('candidate.documents.download', $document->id))
            ->assertForbidden();

        $this->assertDatabaseHas('candidate_documents', [
            'id' => $document->id,
            'candidate_profile_id' => $candidate->candidateProfile->id,
            'processing_status' => 'review_required',
        ]);
    }

    public function test_recruiter_can_search_and_filter_its_own_applications(): void
    {
        $owner = User::create(['name' => 'Owner Search', 'email' => 'search-owner@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $company = $this->company($owner, 'Search Company');
        $recruiter = $this->recruiterFor($company);
        $offer = $this->offer($company, $owner);

        $candidateUser = User::create(['name' => 'Candidate Search', 'email' => 'candidate-search@example.test', 'password' => 'password', 'account_type' => 'candidate']);
        $candidate = CandidateProfile::create([
            'user_id' => $candidateUser->id, 'public_id' => 'FR987654',
            'native_language' => 'fr', 'visibility' => 'private',
        ]);
        Application::create([
            'job_offer_id' => $offer->id, 'candidate_profile_id' => $candidate->id,
            'status' => 'shortlisted', 'submitted_at' => now(),
        ]);

        $response = $this->actingAs($recruiter)->get(route('recruiter.applications.index', [
            'q' => 'FR987', 'status' => 'shortlisted',
        ]));

        $response->assertOk()->assertSee('FR987654')->assertSee('1 candidature(s)');
        $this->actingAs($recruiter)->get(route('recruiter.applications.index', ['q' => 'FR000000']))
            ->assertOk()->assertDontSee('FR987654');
    }

}
