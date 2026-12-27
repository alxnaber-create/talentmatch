<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_switch_supported_interface_locale(): void
    {
        $response = $this->from('/')->get(route('locale.switch', 'en'));

        $response->assertRedirect('/');
        $this->get('/connexion')->assertOk()->assertSee('Access your Linktence workspace.');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->get('/langue/it')->assertNotFound();
    }

    public function test_authenticated_locale_choice_is_saved_to_user_preference(): void
    {
        $user = User::create([
            'name' => 'Candidate',
            'email' => 'locale-candidate@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
            'preferred_locale' => 'fr',
        ]);

        $this->actingAs($user)->from('/candidat/tableau-de-bord')->get(route('locale.switch', 'de'))
            ->assertRedirect('/candidat/tableau-de-bord');

        $this->assertSame('de', $user->fresh()->preferred_locale);
        $this->get('/')->assertOk()->assertSee('Die Recruiting-Plattform, die Talente mit den passenden Chancen verbindet.');
    }
}
