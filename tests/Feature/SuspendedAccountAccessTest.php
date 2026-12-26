<?php

namespace Tests\Feature;

use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuspendedAccountAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_suspended_candidate_is_logged_out_on_the_next_authenticated_request(): void
    {
        $user = User::create([
            'name' => 'Candidate',
            'email' => 'candidate-suspended@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
        ]);

        CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => 'FR123456',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $response = $this->get(route('candidate.dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_suspended_recruiter_cannot_keep_using_an_existing_session(): void
    {
        $user = User::create([
            'name' => 'Recruiter',
            'email' => 'recruiter-suspended@example.test',
            'password' => 'password',
            'account_type' => 'recruiter',
            'status' => 'active',
        ]);

        $this->actingAs($user);
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->get(route('recruiter.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_active_account_can_continue_using_its_authenticated_session(): void
    {
        $user = User::create([
            'name' => 'Active candidate',
            'email' => 'candidate-active@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }
}
