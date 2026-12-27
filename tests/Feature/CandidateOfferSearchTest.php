<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CandidateOfferSearchTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $suffix): Company
    {
        $owner = User::create([
            'name' => 'Owner ' . $suffix,
            'email' => 'offer-owner-' . $suffix . '@example.test',
            'password' => 'password',
            'account_type' => 'admin',
            'status' => 'active',
        ]);

        return Company::create([
            'name' => 'Example ' . $suffix,
            'slug' => 'example-' . $suffix,
            'country_code' => 'BG',
            'status' => 'verified',
            'created_by' => $owner->id,
        ]);
    }

    public function test_candidate_can_filter_published_offers_by_keyword_contract_workplace_and_country(): void
    {
        $candidate = User::create([
            'name' => 'Candidate',
            'email' => 'candidate-offers@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $company = $this->company('matching');
        JobOffer::create([
            'company_id' => $company->id,
            'created_by' => $company->created_by,
            'title' => 'French Customer Support Specialist',
            'slug' => 'french-customer-support-specialist',
            'description' => 'Provide multilingual customer support.',
            'contract_type' => 'permanent',
            'workplace_type' => 'hybrid',
            'country_code' => 'BG',
            'city' => 'Sofia',
            'status' => 'published',
            'published_at' => now(),
        ]);
        JobOffer::create([
            'company_id' => $company->id,
            'created_by' => $company->created_by,
            'title' => 'German Sales Consultant',
            'slug' => 'german-sales-consultant',
            'description' => 'Sales role.',
            'contract_type' => 'freelance',
            'workplace_type' => 'remote',
            'country_code' => 'DE',
            'city' => 'Berlin',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($candidate)->get(route('candidate.offers.index', [
            'q' => 'French Customer Support',
            'contract_type' => 'permanent',
            'workplace_type' => 'hybrid',
            'country' => 'BG',
        ]));

        $response->assertOk();
        $response->assertSee('French Customer Support Specialist');
        $response->assertDontSee('German Sales Consultant');
        $response->assertSee('1 offre(s) trouvée(s).');
    }
}
