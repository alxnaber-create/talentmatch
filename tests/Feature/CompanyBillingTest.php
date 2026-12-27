<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\CompanySubscription;
use App\Models\JobOffer;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CompanyBillingTest extends TestCase
{
    use RefreshDatabase;

    private function companyWithOwner(string $suffix = 'billing'): array
    {
        $owner = User::create([
            'name' => 'Billing Owner',
            'email' => $suffix . '@example.test',
            'password' => 'password',
            'account_type' => 'recruiter',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $company = Company::create([
            'name' => 'Billing Company',
            'slug' => $suffix . '-' . uniqid(),
            'status' => 'verified',
            'created_by' => $owner->id,
        ]);

        CompanyMember::create([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        return [$owner, $company];
    }

    private function configureStripe(): void
    {
        config([
            'services.stripe.key' => 'pk_test_example',
            'services.stripe.secret' => 'sk_test_example',
            'services.stripe.webhook_secret' => 'whsec_example',
            'talentmatch.billing.price_ids.starter.monthly' => 'price_starter_monthly',
            'talentmatch.billing.price_ids.starter.yearly' => 'price_starter_yearly',
            'talentmatch.billing.price_ids.growth.monthly' => 'price_growth_monthly',
            'talentmatch.billing.price_ids.growth.yearly' => 'price_growth_yearly',
            'talentmatch.billing.price_ids.business.monthly' => 'price_business_monthly',
            'talentmatch.billing.price_ids.business.yearly' => 'price_business_yearly',
        ]);
    }

    public function test_billing_page_shows_company_plan_and_pricing(): void
    {
        [$owner] = $this->companyWithOwner();

        $this->actingAs($owner)
            ->get(route('recruiter.billing.index'))
            ->assertOk()
            ->assertSee('Starter')
            ->assertSee('Growth')
            ->assertSee('Business')
            ->assertSee('14 jours');
    }

    public function test_checkout_creates_a_fourteen_day_trial_for_the_selected_company_plan(): void
    {
        $this->configureStripe();
        [$owner] = $this->companyWithOwner('checkout');

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
            ], 200),
        ]);

        $response = $this->actingAs($owner)->post(route('recruiter.billing.checkout'), [
            'plan' => 'growth',
            'interval' => 'monthly',
        ]);

        $response->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        // Repeated submits from any browser session must not create a
        // second Stripe Checkout session for the same company and plan.
        $this->actingAs($owner)->post(route('recruiter.billing.checkout'), [
            'plan' => 'growth',
            'interval' => 'monthly',
        ])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        $idempotencyKeys = Http::recorded()
            ->map(fn ($recorded) => $recorded[0]->header('Idempotency-Key')[0] ?? null)
            ->unique()
            ->values();
        $this->assertCount(1, $idempotencyKeys);
        $this->assertNotEmpty($idempotencyKeys->first());

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request['line_items[0][price]'] === 'price_growth_monthly'
                && (string) $request['subscription_data[trial_period_days]'] === '14'
                && $request['payment_method_collection'] === 'if_required'
                && $request['subscription_data[trial_settings][end_behavior][missing_payment_method]'] === 'cancel'
                && $request['subscription_data[metadata][plan]'] === 'growth'
                && $request['subscription_data[metadata][company_id]'] !== null;
        });
    }

    public function test_checkout_idempotency_scope_changes_when_the_configured_stripe_price_changes(): void
    {
        $this->configureStripe();
        [$owner] = $this->companyWithOwner('checkout-price-change');

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::sequence()
                ->push(['id' => 'cs_test_first', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_first'])
                ->push(['id' => 'cs_test_second', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_second']),
        ]);

        $this->actingAs($owner)->post(route('recruiter.billing.checkout'), [
            'plan' => 'growth', 'interval' => 'monthly',
        ])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_first');

        config(['talentmatch.billing.price_ids.growth.monthly' => 'price_growth_monthly_revised']);

        $this->actingAs($owner)->post(route('recruiter.billing.checkout'), [
            'plan' => 'growth', 'interval' => 'monthly',
        ])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_second');

        $idempotencyKeys = Http::recorded()
            ->map(fn ($recorded) => $recorded[0]->header('Idempotency-Key')[0] ?? null)
            ->values();

        $this->assertCount(2, $idempotencyKeys);
        $this->assertNotSame($idempotencyKeys[0], $idempotencyKeys[1]);
    }

    public function test_free_plan_enforces_one_active_offer(): void
    {
        [$owner, $company] = $this->companyWithOwner('free-limit');
        JobOffer::create([
            'company_id' => $company->id,
            'created_by' => $owner->id,
            'title' => 'First role',
            'slug' => 'first-role',
            'description' => 'A sufficiently detailed role description.',
            'status' => 'published',
        ]);

        try {
            app(BillingService::class)->assertCanCreateOffer($company);
            $this->fail('The Free plan should not allow a second active offer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('billing', $exception->errors());
        }
    }

    public function test_signed_subscription_webhook_updates_company_subscription_and_is_idempotent(): void
    {
        $this->configureStripe();
        [, $company] = $this->companyWithOwner('webhook');
        $timestamp = time();
        $body = json_encode([
            'id' => 'evt_subscription_created_123',
            'type' => 'customer.subscription.created',
            'data' => [
                'object' => [
                    'id' => 'sub_test_123',
                    'customer' => 'cus_test_123',
                    'customer_email' => 'candidate-private@example.test',
                    'customer_address' => ['line1' => 'Private Street 12', 'city' => 'Sofia'],
                    'status' => 'trialing',
                    'metadata' => [
                        'company_id' => (string) $company->id,
                        'plan' => 'growth',
                        'billing_interval' => 'monthly',
                    ],
                    'items' => ['data' => [['price' => ['id' => 'price_growth_monthly']]]],
                    'trial_end' => $timestamp + 1209600,
                    'current_period_start' => $timestamp,
                    'current_period_end' => $timestamp + 2678400,
                    'cancel_at_period_end' => false,
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec_example');
        $server = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't=' . $timestamp . ',v1=' . $signature,
        ];

        $this->call('POST', '/stripe/webhook', [], [], [], $server, $body)->assertOk();
        $this->assertDatabaseHas('company_subscriptions', [
            'company_id' => $company->id,
            'stripe_subscription_id' => 'sub_test_123',
            'stripe_customer_id' => 'cus_test_123',
            'plan' => 'growth',
            'status' => 'trialing',
        ]);
        $this->assertDatabaseHas('stripe_webhook_events', [
            'stripe_event_id' => 'evt_subscription_created_123',
        ]);
        $storedEvent = \App\Models\StripeWebhookEvent::where('stripe_event_id', 'evt_subscription_created_123')->firstOrFail();
        $this->assertSame('sub_test_123', $storedEvent->payload['object_id']);
        $this->assertArrayNotHasKey('customer_email', $storedEvent->payload);
        $this->assertArrayNotHasKey('customer_address', $storedEvent->payload);
        $this->assertStringNotContainsString('candidate-private@example.test', json_encode($storedEvent->payload));

        $this->call('POST', '/stripe/webhook', [], [], [], $server, $body)->assertOk();
        $this->assertSame(1, CompanySubscription::where('company_id', $company->id)->count());
    }

    public function test_invalid_stripe_webhook_signature_is_rejected(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_example']);
        $body = '{"id":"evt_invalid","type":"customer.subscription.updated","data":{"object":[]}}';

        $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't=' . time() . ',v1=invalid',
        ], $body)->assertBadRequest();
    }

    public function test_subscription_sync_ignores_invalid_billing_interval_metadata(): void
    {
        $this->configureStripe();
        [, $company] = $this->companyWithOwner('invalid-webhook-interval');

        app(BillingService::class)->syncStripeSubscription([
            'id' => 'sub_invalid_interval',
            'customer' => 'cus_invalid_interval',
            'status' => 'trialing',
            'metadata' => [
                'company_id' => (string) $company->id,
                'plan' => 'growth',
                'billing_interval' => 'unexpected',
            ],
            'items' => ['data' => [['price' => ['id' => 'price_growth_monthly']]]],
        ]);

        $this->assertDatabaseMissing('company_subscriptions', [
            'company_id' => $company->id,
        ]);
    }

    public function test_subscription_sync_ignores_missing_stripe_subscription_id(): void
    {
        $this->configureStripe();
        [, $company] = $this->companyWithOwner('missing-webhook-subscription-id');

        app(BillingService::class)->syncStripeSubscription([
            'customer' => 'cus_missing_id',
            'status' => 'trialing',
            'metadata' => [
                'company_id' => (string) $company->id,
                'plan' => 'growth',
                'billing_interval' => 'monthly',
            ],
            'items' => ['data' => [['price' => ['id' => 'price_growth_monthly']]]],
        ]);

        $this->assertDatabaseMissing('company_subscriptions', [
            'company_id' => $company->id,
        ]);
    }

    public function test_older_subscription_webhook_cannot_overwrite_newer_billing_state(): void
    {
        $this->configureStripe();
        [, $company] = $this->companyWithOwner('out-of-order-subscription-events');
        $service = app(BillingService::class);

        $base = [
            'id' => 'sub_ordered_events',
            'customer' => 'cus_ordered_events',
            'metadata' => [
                'company_id' => (string) $company->id,
                'plan' => 'growth',
                'billing_interval' => 'monthly',
            ],
            'items' => ['data' => [['price' => ['id' => 'price_growth_monthly']]]],
        ];

        $service->syncStripeSubscription($base + ['status' => 'active'], 200);
        $service->syncStripeSubscription($base + ['status' => 'past_due'], 100);

        $subscription = CompanySubscription::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(200, $subscription->metadata['stripe_event_created']);
    }

    public function test_older_invoice_payment_failure_cannot_downgrade_newer_active_subscription(): void
    {
        $this->configureStripe();
        [, $company] = $this->companyWithOwner('out-of-order-invoice-events');
        CompanySubscription::create([
            'company_id' => $company->id,
            'plan' => 'growth',
            'billing_interval' => 'monthly',
            'stripe_customer_id' => 'cus_invoice_order',
            'stripe_subscription_id' => 'sub_invoice_order',
            'stripe_price_id' => 'price_growth_monthly',
            'status' => 'active',
            'metadata' => ['stripe_event_created' => 200, 'stripe_status' => 'active'],
        ]);

        $timestamp = time();
        $body = json_encode([
            'id' => 'evt_old_invoice_failure',
            'type' => 'invoice.payment_failed',
            'created' => 100,
            'data' => ['object' => ['subscription' => 'sub_invoice_order']],
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec_example');

        $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't=' . $timestamp . ',v1=' . $signature,
        ], $body)->assertOk();

        $subscription = CompanySubscription::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(200, $subscription->metadata['stripe_event_created']);
    }
}
