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
        $response = $this->from('/')->post(route('locale.switch', 'en'));

        $response->assertRedirect('/');
        $this->get('/connexion')->assertOk()->assertSee('Access your Linktence workspace.');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->post('/langue/it')->assertNotFound();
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

        $this->actingAs($user)->from('/candidat/tableau-de-bord')->post(route('locale.switch', 'de'))
            ->assertRedirect(route('home'));

        $this->assertSame('de', $user->fresh()->preferred_locale);
        $this->get('/')->assertOk()->assertSee('Die Recruiting-Plattform, die Talente mit den passenden Chancen verbindet.');
    }

    public function test_recruiter_translation_catalog_covers_offers_applications_and_billing_in_all_supported_locales(): void
    {
        foreach (['fr', 'en', 'de', 'es'] as $locale) {
            foreach (['offers_title', 'matching_criteria', 'applications_title', 'billing_title', 'trialing', 'onsite'] as $key) {
                $translation = __('recruiter.' . $key, [], $locale);
                $this->assertNotSame('recruiter.' . $key, $translation, "Missing recruiter.{$key} translation for {$locale}.");
                $this->assertIsString($translation);
                $this->assertNotSame('', $translation);
            }
        }
    }
}
