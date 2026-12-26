<?php

namespace Tests\Feature;

use App\Models\CandidateNotification;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CandidateNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(string $email): array
    {
        $user = User::create([
            'name' => 'Candidate',
            'email' => $email,
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $profile = CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => strtoupper(substr(md5($email), 0, 8)),
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        return [$user, $profile];
    }

    public function test_candidate_can_view_own_notifications_and_dashboard_preview(): void
    {
        [$user, $profile] = $this->candidate('candidate-notifications@example.test');
        CandidateNotification::create([
            'candidate_profile_id' => $profile->id,
            'type' => 'original_cv_shared',
            'title' => 'Votre CV original a été partagé',
            'body' => 'Une entreprise a reçu un accès temporaire à votre CV.',
            'data' => ['application_id' => 42],
        ]);

        $this->actingAs($user)
            ->get(route('candidate.notifications.index'))
            ->assertOk()
            ->assertSee('Votre CV original a été partagé');

        $this->actingAs($user)
            ->get(route('candidate.dashboard'))
            ->assertOk()
            ->assertSee('Notifications')
            ->assertSee('1 notification(s) non lue(s)');
    }

    public function test_candidate_can_mark_own_notification_as_read(): void
    {
        [$user, $profile] = $this->candidate('candidate-read@example.test');
        $notification = CandidateNotification::create([
            'candidate_profile_id' => $profile->id,
            'type' => 'original_cv_shared',
            'title' => 'Votre CV original a été partagé',
            'body' => 'Une entreprise a reçu un accès temporaire à votre CV.',
        ]);

        $this->actingAs($user)
            ->post(route('candidate.notifications.read', $notification->id))
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_candidate_cannot_mark_another_candidates_notification_as_read(): void
    {
        [$user] = $this->candidate('candidate-one@example.test');
        [, $otherProfile] = $this->candidate('candidate-two@example.test');
        $notification = CandidateNotification::create([
            'candidate_profile_id' => $otherProfile->id,
            'type' => 'original_cv_shared',
            'title' => 'Notification privée',
            'body' => 'Contenu privé.',
        ]);

        $this->actingAs($user)
            ->post(route('candidate.notifications.read', $notification->id))
            ->assertRedirect();

        $this->assertNull($notification->fresh()->read_at);
    }
}
