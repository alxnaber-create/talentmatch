<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function subscriptionFor(Company $company): ?CompanySubscription
    {
        return $company->subscription;
    }

    public function effectivePlan(Company $company): string
    {
        $subscription = $this->subscriptionFor($company);

        return $subscription && $subscription->grantsPaidAccess()
            ? $subscription->plan
            : 'free';
    }

    public function limitsFor(Company $company): array
    {
        return config('talentmatch.billing.plans.' . $this->effectivePlan($company), config('talentmatch.billing.plans.free'));
    }

    public function assertCanCreateOffer(Company $company): void
    {
        Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

        $limit = $this->limitsFor($company)['max_active_offers'];
        $count = $company->offers()->whereIn('status', ['pending_review', 'published'])->count();

        if ($count >= $limit) {
            throw ValidationException::withMessages([
                'billing' => "La limite de {$limit} offre(s) active(s) de votre formule est atteinte. Passez à une formule supérieure pour continuer.",
            ]);
        }
    }

    public function assertCanAcceptInvitation(Company $company): void
    {
        Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

        $limit = $this->limitsFor($company)['max_members'];
        if ($company->members()->where('status', 'active')->count() >= $limit) {
            throw ValidationException::withMessages([
                'invitation' => "La limite de {$limit} utilisateur(s) de votre formule est atteinte. Le propriétaire doit changer de formule avant l’acceptation de cette invitation.",
            ]);
        }
    }

    public function assertCanInviteMember(Company $company): void
    {
        Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

        $limit = $this->limitsFor($company)['max_members'];
        $members = $company->members()->where('status', 'active')->count();
        $pending = $company->invitations()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();

        if ($members + $pending >= $limit) {
            throw ValidationException::withMessages([
                'email' => "La limite de {$limit} utilisateur(s) de votre formule est atteinte. Passez à une formule supérieure pour inviter un collaborateur.",
            ]);
        }
    }

    public function stripeConfigured(): bool
    {
        if (!filled(config('services.stripe.secret')) || !filled(config('services.stripe.key')) || !filled(config('services.stripe.webhook_secret'))) {
            return false;
        }

        foreach (config('talentmatch.billing.price_ids', []) as $intervals) {
            foreach (['monthly', 'yearly'] as $interval) {
                if (!filled($intervals[$interval] ?? null)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function createCheckout(Company $company, string $plan, string $interval, Request $request): string
    {
        abort_unless($this->stripeConfigured(), 503, 'La facturation en ligne n’est pas encore configurée.');
        abort_unless(isset(config('talentmatch.billing.price_ids')[$plan][$interval]), 422, 'Formule ou périodicité invalide.');

        $priceId = config("talentmatch.billing.price_ids.{$plan}.{$interval}");
        abort_unless(filled($priceId), 503, 'Le tarif Stripe correspondant n’est pas configuré.');

        $subscription = $company->subscription;
        if ($subscription && $subscription->stripe_subscription_id && $subscription->grantsPaidAccess()) {
            abort(409, 'Un abonnement est déjà actif. Utilisez le portail de facturation pour le gérer.');
        }

        $payload = [
            'mode' => 'subscription',
            'payment_method_collection' => 'if_required',
            'success_url' => route('recruiter.billing.index') . '?checkout=success',
            'cancel_url' => route('recruiter.billing.index') . '?checkout=cancelled',
            'client_reference_id' => (string) $company->id,
            'line_items[0][price]' => $priceId,
            'line_items[0][quantity]' => 1,
            'subscription_data[trial_period_days]' => (int) config('talentmatch.billing.trial_days', 14),
            'subscription_data[trial_settings][end_behavior][missing_payment_method]' => 'cancel',
            'subscription_data[metadata][company_id]' => (string) $company->id,
            'subscription_data[metadata][plan]' => $plan,
            'subscription_data[metadata][billing_interval]' => $interval,
            'metadata[company_id]' => (string) $company->id,
            'metadata[plan]' => $plan,
            'metadata[billing_interval]' => $interval,
            'allow_promotion_codes' => 'true',
        ];

        if (config('services.stripe.automatic_tax')) {
            $payload['automatic_tax[enabled]'] = 'true';
            $payload['tax_id_collection[enabled]'] = 'true';
            $payload['billing_address_collection'] = 'required';
        }

        if ($subscription?->stripe_customer_id) {
            $payload['customer'] = $subscription->stripe_customer_id;
        } else {
            $payload['customer_email'] = $request->user()->email;
        }

        // Scope the key to one company's selected plan and interval so
        // concurrent submits from different tabs or browsers cannot create
        // duplicate Checkout sessions. Stripe expires idempotency keys after
        // at least 24 hours, allowing a later intentional retry.
        $idempotencyMaterial = implode('|', [
            'checkout',
            $company->id,
            $plan,
            $interval,
            $priceId,
        ]);
        $idempotencyKey = 'linktence-checkout-' . hash_hmac(
            'sha256',
            $idempotencyMaterial,
            (string) config('app.key')
        );

        $response = Http::asForm()
            ->withBasicAuth(config('services.stripe.secret'), '')
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('https://api.stripe.com/v1/checkout/sessions', $payload)
            ->throw()
            ->json();

        abort_unless(filled($response['url'] ?? null), 502, 'Stripe n’a pas retourné de lien de paiement.');

        return $response['url'];
    }

    public function createPortal(Company $company): string
    {
        abort_unless($this->stripeConfigured(), 503, 'La facturation en ligne n’est pas encore configurée.');
        $customerId = $company->subscription?->stripe_customer_id;
        abort_unless(filled($customerId), 404, 'Aucun client Stripe n’est associé à cette entreprise.');

        $response = Http::asForm()
            ->withBasicAuth(config('services.stripe.secret'), '')
            ->post('https://api.stripe.com/v1/billing_portal/sessions', [
                'customer' => $customerId,
                'return_url' => route('recruiter.billing.index'),
            ])
            ->throw()
            ->json();

        abort_unless(filled($response['url'] ?? null), 502, 'Stripe n’a pas retourné de lien de gestion.');

        return $response['url'];
    }

    public function verifyWebhook(Request $request): bool
    {
        $header = (string) $request->header('Stripe-Signature');
        $secret = (string) config('services.stripe.webhook_secret');
        if ($header === '' || $secret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$key, $value] = array_pad(explode('=', trim($piece), 2), 2, null);
            if ($key && $value !== null) {
                $parts[$key][] = $value;
            }
        }

        $timestamp = (int) ($parts['t'][0] ?? 0);
        if (!$timestamp || abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $request->getContent(), $secret);
        foreach ($parts['v1'] ?? [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function syncStripeSubscription(array $stripeSubscription, ?int $eventCreated = null): void
    {
        $companyId = (int) ($stripeSubscription['metadata']['company_id'] ?? 0);
        $plan = (string) ($stripeSubscription['metadata']['plan'] ?? '');
        $interval = (string) ($stripeSubscription['metadata']['billing_interval'] ?? '');
        $company = Company::find($companyId);

        if (
            !$company
            || !isset(config('talentmatch.billing.plans')[$plan])
            || $plan === 'free'
            || !in_array($interval, ['monthly', 'yearly'], true)
        ) {
            return;
        }

        $priceId = $stripeSubscription['items']['data'][0]['price']['id'] ?? null;
        $expectedPriceId = config("talentmatch.billing.price_ids.{$plan}.{$interval}");
        if (!filled($expectedPriceId) || !filled($priceId) || !hash_equals($expectedPriceId, $priceId)) {
            return;
        }

        $incomingSubscriptionId = (string) ($stripeSubscription['id'] ?? '');
        if ($incomingSubscriptionId === '') {
            return;
        }
        Company::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
        $currentSubscription = CompanySubscription::where('company_id', $company->id)->lockForUpdate()->first();
        $lastEventCreated = $currentSubscription?->metadata['stripe_event_created'] ?? null;
        if ($eventCreated !== null && $lastEventCreated !== null && $eventCreated < (int) $lastEventCreated) {
            return;
        }
        if (
            $currentSubscription
            && $currentSubscription->stripe_subscription_id
            && $currentSubscription->stripe_subscription_id !== $incomingSubscriptionId
            && $currentSubscription->grantsPaidAccess()
        ) {
            return;
        }

        $status = (string) ($stripeSubscription['status'] ?? 'incomplete');
        $periodStart = $stripeSubscription['current_period_start'] ?? null;
        $periodEnd = $stripeSubscription['current_period_end'] ?? null;
        $trialEnd = $stripeSubscription['trial_end'] ?? null;
        $canceledAt = $stripeSubscription['canceled_at'] ?? null;

        $metadata = $currentSubscription?->metadata ?? [];
        $metadata['stripe_status'] = $status;
        if ($eventCreated !== null) {
            $metadata['stripe_event_created'] = $eventCreated;
        }

        CompanySubscription::updateOrCreate(
            ['company_id' => $company->id],
            [
                'plan' => $plan,
                'billing_interval' => in_array($interval, ['monthly', 'yearly'], true) ? $interval : null,
                'stripe_customer_id' => $stripeSubscription['customer'] ?? null,
                'stripe_subscription_id' => $stripeSubscription['id'] ?? null,
                'stripe_price_id' => $priceId,
                'status' => $status,
                'trial_ends_at' => $trialEnd ? now()->setTimestamp($trialEnd) : null,
                'current_period_starts_at' => $periodStart ? now()->setTimestamp($periodStart) : null,
                'current_period_ends_at' => $periodEnd ? now()->setTimestamp($periodEnd) : null,
                'cancel_at_period_end' => (bool) ($stripeSubscription['cancel_at_period_end'] ?? false),
                'canceled_at' => $canceledAt ? now()->setTimestamp($canceledAt) : null,
                'metadata' => $metadata,
            ]
        );
    }
}
