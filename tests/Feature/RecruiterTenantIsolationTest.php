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
}
