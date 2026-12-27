<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\JobOffer;
use App\Models\JobRequirement;
use App\Models\User;
use App\Services\Matching\DeterministicMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeterministicMatchingTest extends TestCase
{
    use RefreshDatabase;

    private function application(array $profileData = []): Application
    {
        $owner = User::create(['name' => 'Company owner', 'email' => 'owner-match@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $company = Company::create(['name' => 'Match Co', 'slug' => 'match-co', 'status' => 'verified', 'created_by' => $owner->id]);
        $candidate = User::create(['name' => 'Candidate', 'email' => 'candidate-match@example.test', 'password' => 'password', 'account_type' => 'candidate']);
        $profile = CandidateProfile::create(array_merge([
            'user_id' => $candidate->id,
            'public_id' => 'FR987654',
            'native_language' => 'fr',
            'visibility' => 'private',
            'skills' => ['Excel', 'Salesforce'],
            'languages' => [['code' => 'en', 'level' => 'B2']],
            'years_experience' => 4,
        ], $profileData));
        $offer = JobOffer::create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'title' => 'Support specialist',
            'slug' => 'support-specialist',
            'description' => 'A customer support position.',
            'status' => 'published',
        ]);

        return Application::create([
            'job_offer_id' => $offer->id,
            'candidate_profile_id' => $profile->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }

    public function test_scorecard_explains_weighted_skill_language_and_experience_matches(): void
    {
        $application = $this->application();
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'skill', 'name' => 'Excel', 'importance' => 'required', 'weight' => 3]);
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'language', 'name' => 'en', 'importance' => 'required', 'weight' => 2, 'minimum_level' => 'B2']);
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'experience', 'name' => '3', 'importance' => 'preferred', 'weight' => 1]);

        $scorecard = app(DeterministicMatchingService::class)->calculate($application);

        $this->assertSame(100, $scorecard->score);
        $this->assertSame(['matched', 'matched', 'matched'], array_column($scorecard->breakdown, 'status'));
        $this->assertSame('rules-v1', $scorecard->algorithm_version);
    }

    public function test_missing_declared_competency_reduces_score_but_unknown_criteria_are_not_scored_as_failures(): void
    {
        $application = $this->application();
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'skill', 'name' => 'Excel', 'importance' => 'required', 'weight' => 1]);
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'skill', 'name' => 'Python', 'importance' => 'required', 'weight' => 1]);
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'other', 'name' => 'Team leadership', 'importance' => 'preferred', 'weight' => 10]);

        $scorecard = app(DeterministicMatchingService::class)->calculate($application);

        $this->assertSame(50, $scorecard->score);
        $statuses = array_column($scorecard->breakdown, 'status');
        sort($statuses);
        $expected = ['matched', 'missing', 'unverified'];
        sort($expected);
        $this->assertSame($expected, $statuses);
    }

    public function test_language_level_below_minimum_is_not_a_match(): void
    {
        $application = $this->application();
        JobRequirement::create(['job_offer_id' => $application->job_offer_id, 'category' => 'language', 'name' => 'en', 'importance' => 'required', 'weight' => 1, 'minimum_level' => 'C1']);

        $scorecard = app(DeterministicMatchingService::class)->calculate($application);

        $this->assertSame(0, $scorecard->score);
        $this->assertSame('missing', $scorecard->breakdown[0]['status']);
    }

    public function test_recruiter_can_save_structured_weighted_requirements_with_a_new_offer(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'offer-owner@example.test', 'password' => 'password', 'account_type' => 'admin']);
        $company = Company::create(['name' => 'Offer Co', 'slug' => 'offer-co', 'status' => 'verified', 'created_by' => $owner->id]);
        $recruiter = User::create(['name' => 'Recruiter', 'email' => 'offer-recruiter@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'status' => 'active']);

        $response = $this->actingAs($recruiter)->post(route('recruiter.offers.store'), [
            'title' => 'French customer support',
            'description' => 'Handle customer requests and provide professional support.',
            'contract_type' => 'permanent',
            'workplace_type' => 'hybrid',
            'country_code' => 'BG',
            'requirements' => [
                ['category' => 'skill', 'name' => 'Salesforce', 'importance' => 'required', 'weight' => 5],
                ['category' => 'language', 'name' => 'fr', 'importance' => 'required', 'weight' => 4, 'minimum_level' => 'C1'],
                ['category' => 'experience', 'name' => '2', 'importance' => 'preferred', 'weight' => 2],
            ],
        ]);

        $response->assertRedirect(route('recruiter.offers.index'));
        $offer = JobOffer::where('company_id', $company->id)->firstOrFail();
        $this->assertDatabaseCount('job_requirements', 3);
        $this->assertDatabaseHas('job_requirements', ['job_offer_id' => $offer->id, 'category' => 'language', 'name' => 'fr', 'minimum_level' => 'C1', 'weight' => 4]);
    }


    public function test_declared_native_language_is_not_assumed_to_be_a_certified_cefr_level(): void
    {
        $application = $this->application();
        JobRequirement::create([
            'job_offer_id' => $application->job_offer_id,
            'category' => 'language',
            'name' => 'fr',
            'importance' => 'required',
            'weight' => 5,
            'minimum_level' => 'C1',
        ]);

        $scorecard = app(DeterministicMatchingService::class)->calculate($application);

        $this->assertSame('unverified', $scorecard->breakdown[0]['status']);
        $this->assertStringContainsString('Langue maternelle déclarée', $scorecard->breakdown[0]['evidence']);
    }

}
