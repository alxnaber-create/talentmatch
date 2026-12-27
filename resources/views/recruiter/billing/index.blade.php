@extends('layouts.app')
@section('title', __('recruiter.billing_title'))
@section('content')
<div class="card">
    <span class="pill">Linktence · {{ __('recruiter.billing_title') }}</span>
    <h1 style="margin-top:14px">{{ __('recruiter.company_subscription', ['company' => $company->name]) }}</h1>
    <p class="muted">{{ __('recruiter.billing_intro') }}</p>

    @if(request('checkout') === 'success')
        <div class="alert">{{ __('recruiter.stripe_return') }}</div>
    @elseif(request('checkout') === 'cancelled')
        <p class="hint">{{ __('recruiter.payment_cancelled') }}</p>
    @endif

    <div class="grid" style="margin:24px 0">
        <div class="card">
            <p class="muted">{{ __('recruiter.current_plan') }}</p>
            <h2>{{ $plans[$currentPlan]['name'] }}</h2>
            <p>{{ __('recruiter.'.($subscription?->status ?? 'free')) }}</p>
            @if($subscription?->trial_ends_at && $subscription->trial_ends_at->isFuture())
                <p class="muted">{{ __('recruiter.trial_ends') }} : {{ $subscription->trial_ends_at->format('d/m/Y') }}</p>
            @endif
            @if($subscription?->current_period_ends_at)
                <p class="muted">{{ __('recruiter.next_due') }} : {{ $subscription->current_period_ends_at->format('d/m/Y') }}</p>
            @endif
            @if($subscription?->cancel_at_period_end)
                <p class="hint">{{ __('recruiter.cancel_scheduled') }}</p>
            @endif
        </div>
        <div class="card">
            <p class="muted">{{ __('recruiter.plan_limits') }}</p>
            <h2>{{ $limits['max_members'] }} {{ __('recruiter.users') }}</h2>
            <p>{{ $limits['max_active_offers'] }} {{ __('recruiter.active_offers') }}</p>
            <p class="muted">{{ __('recruiter.users_count') }} : {{ $company->members()->where('status', 'active')->count() }} · {{ __('recruiter.active_offers_count') }} : {{ $company->offers()->whereIn('status', ['pending_review', 'published'])->count() }}</p>
        </div>
    </div>

    @if($subscription?->stripe_customer_id && $membership->role === 'owner')
        <form method="post" action="{{ route('recruiter.billing.portal') }}" style="margin:18px 0">
            @csrf
            <button class="btn secondary" type="submit">{{ __('recruiter.manage_stripe') }}</button>
        </form>
    @endif

    <h2 style="margin-top:32px">{{ __('recruiter.choose_plan') }}</h2>
    @if($hasActiveSubscription)
        <p class="hint">{{ __('recruiter.active_subscription_notice') }}</p>
    @endif
    <p class="muted">{{ __('recruiter.trial_details') }}</p>
    @if(!$stripeConfigured)
        <p class="hint">{{ __('recruiter.stripe_not_ready') }}</p>
    @endif

    <div class="grid" style="margin-top:18px">
        @foreach(['starter', 'growth', 'business'] as $planKey)
            @php($plan = $plans[$planKey])
            <div class="card">
                <h2>{{ $plan['name'] }}</h2>
                <p><strong>{{ number_format($plan['monthly_amount'] / 100, 0, ',', ' ') }} €</strong> {{ __('recruiter.per_month') }}</p>
                <p class="muted">{{ number_format($plan['annual_amount'] / 100, 0, ',', ' ') }} € {{ __('recruiter.per_year') }}</p>
                <p>{{ $plan['max_members'] }} {{ __('recruiter.max_users') }}</p>
                <p>{{ $plan['max_active_offers'] }} {{ __('recruiter.max_offers') }}</p>
                @if($membership->role === 'owner' && !$hasActiveSubscription)
                    <form method="post" action="{{ route('recruiter.billing.checkout') }}">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $planKey }}">
                        <div class="field">
                            <label for="interval-{{ $planKey }}">{{ __('recruiter.billing_interval') }}</label>
                            <select id="interval-{{ $planKey }}" name="interval">
                                <option value="monthly">{{ __('recruiter.monthly') }}</option>
                                <option value="yearly">{{ __('recruiter.yearly') }}</option>
                            </select>
                        </div>
                        <button class="btn full" type="submit" @disabled(!$stripeConfigured)>{{ __('recruiter.choose') }} {{ $plan['name'] }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    @if($errors->any())
        <div class="hint" style="margin-top:20px">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    <p class="muted" style="margin-top:28px;font-size:13px">{{ __('recruiter.billing_footer') }}</p>
</div>
@endsection
