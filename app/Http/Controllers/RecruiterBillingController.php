<?php

namespace App\Http\Controllers;

use App\Models\CompanyMember;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecruiterBillingController extends Controller
{
    private function membership(Request $request): CompanyMember
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $memberships = $request->user()->companyMemberships()
            ->with('company.subscription')
            ->where('status', 'active')
            ->get();

        abort_unless($memberships->count() === 1, 403, 'Un seul rattachement actif à une entreprise est requis.');
        return $memberships->first();
    }

    private function assertBillingManager(CompanyMember $membership): void
    {
        abort_unless($membership->role === 'owner', 403, 'Seul le propriétaire de l’entreprise peut modifier l’abonnement.');
    }

    public function index(Request $request, BillingService $billing): View
    {
        $membership = $this->membership($request);
        $company = $membership->company;
        $subscription = $company->subscription;
        $plans = config('talentmatch.billing.plans');
        $currentPlan = $billing->effectivePlan($company);
        $limits = $billing->limitsFor($company);
        $hasActiveSubscription = $subscription?->grantsPaidAccess() ?? false;

        return view('recruiter.billing.index', compact(
            'company', 'subscription', 'plans', 'currentPlan', 'limits', 'membership', 'hasActiveSubscription'
        ) + ['stripeConfigured' => $billing->stripeConfigured()]);
    }

    public function checkout(Request $request, BillingService $billing): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->assertBillingManager($membership);
        $data = $request->validate([
            'plan' => ['required', 'in:starter,growth,business'],
            'interval' => ['required', 'in:monthly,yearly'],
        ]);

        return redirect()->away($billing->createCheckout(
            $membership->company,
            $data['plan'],
            $data['interval'],
            $request
        ));
    }

    public function portal(Request $request, BillingService $billing): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->assertBillingManager($membership);

        return redirect()->away($billing->createPortal($membership->company));
    }
}
