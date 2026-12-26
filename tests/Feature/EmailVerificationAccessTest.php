<?php

namespace Tests\Feature;

use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $type, string $email, bool $verified = false): User
    {
        return User::create([
            'name' => ucfirst($type),
            'email' => $email,
            'password' => 'password',
            'account_type' => $type,
            'status' => 'active',
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    public function test_unverified_candidate_is_redirected_from_dashboard_but_can_open_verification_notice(): void
    {
        $user = $this->user('candidate', 'candidate-unverified@example.test');

        $this->actingAs($user)
            ->get(route('candidate.dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_recruiter_is_redirected_from_dashboard_to_verification_notice(): void
    {
        $user = $this->user('recruiter', 'recruiter-unverified@example.test');

        $this->actingAs($user)
            ->get(route('recruiter.dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))->assertOk();
    }

    public function test_unverified_candidate_cannot_access_application_history(): void
    {
        $user = $this->user('candidate', 'candidate-applications@example.test');

        $this->actingAs($user)
            ->get(route('candidate.applications.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_unverified_user_can_request_another_verification_email(): void
    {
        Notification::fake();
        $user = $this->user('candidate', 'candidate-resend@example.test');

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verified_candidate_can_access_dashboard(): void
    {
        $user = $this->user('candidate', 'candidate-verified@example.test', true);
        CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => 'FR123456',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        $this->actingAs($user)
            ->get(route('candidate.dashboard'))
            ->assertOk();
    }
}
