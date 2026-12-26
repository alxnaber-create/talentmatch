@extends('layouts.app')
@section('title', 'Abonnement et facturation')
@section('content')
<div class="card">
    <span class="pill">TalentMatch · Facturation</span>
    <h1 style="margin-top:14px">Abonnement de {{ $company->name }}</h1>
    <p class="muted">L’abonnement est rattaché à votre entreprise et couvre l’ensemble de son équipe.</p>

    @if(request('checkout') === 'success')
        <div class="alert">Retour de Stripe reçu. Votre abonnement sera activé dès confirmation du webhook Stripe.</div>
    @elseif(request('checkout') === 'cancelled')
        <p class="hint">Le paiement a été annulé. Aucun abonnement n’a été modifié.</p>
    @endif

    <div class="grid" style="margin:24px 0">
        <div class="card">
            <p class="muted">Formule actuelle</p>
            <h2>{{ $plans[$currentPlan]['name'] }}</h2>
            <p>{{ $subscription?->status ?? 'free' }}</p>
            @if($subscription?->trial_ends_at && $subscription->trial_ends_at->isFuture())
                <p class="muted">Fin de l’essai : {{ $subscription->trial_ends_at->format('d/m/Y') }}</p>
            @endif
            @if($subscription?->current_period_ends_at)
                <p class="muted">Prochaine échéance / fin de période : {{ $subscription->current_period_ends_at->format('d/m/Y') }}</p>
            @endif
            @if($subscription?->cancel_at_period_end)
                <p class="hint">Résiliation programmée en fin de période.</p>
            @endif
        </div>
        <div class="card">
            <p class="muted">Limites de la formule active</p>
            <h2>{{ $limits['max_members'] }} utilisateur(s)</h2>
            <p>{{ $limits['max_active_offers'] }} offre(s) active(s)</p>
            <p class="muted">Utilisateurs : {{ $company->members()->where('status', 'active')->count() }} · Offres actives : {{ $company->offers()->whereIn('status', ['pending_review', 'published'])->count() }}</p>
        </div>
    </div>

    @if($subscription?->stripe_customer_id && $membership->role === 'owner')
        <form method="post" action="{{ route('recruiter.billing.portal') }}" style="margin:18px 0">
            @csrf
            <button class="btn secondary" type="submit">Gérer mon abonnement sur Stripe</button>
        </form>
    @endif

    <h2 style="margin-top:32px">Choisir une formule</h2>
    @if($hasActiveSubscription)
        <p class="hint">Votre abonnement est actif. Pour modifier votre formule ou résilier, utilisez le portail Stripe ci-dessus.</p>
    @endif
    <p class="muted">Essai gratuit de 14 jours sur la formule choisie. Aucun paiement pendant l’essai ; les tarifs sont en euros HT.</p>
    @if(!$stripeConfigured)
        <p class="hint">Le paiement en ligne sera activé lorsque les clés API et les identifiants de prix Stripe auront été configurés.</p>
    @endif

    <div class="grid" style="margin-top:18px">
        @foreach(['starter', 'growth', 'business'] as $planKey)
            @php($plan = $plans[$planKey])
            <div class="card">
                <h2>{{ $plan['name'] }}</h2>
                <p><strong>{{ number_format($plan['monthly_amount'] / 100, 0, ',', ' ') }} €</strong> HT / mois</p>
                <p class="muted">{{ number_format($plan['annual_amount'] / 100, 0, ',', ' ') }} € HT / an · deux mois offerts</p>
                <p>{{ $plan['max_members'] }} utilisateurs maximum</p>
                <p>{{ $plan['max_active_offers'] }} offres actives maximum</p>
                @if($membership->role === 'owner' && !$hasActiveSubscription)
                    <form method="post" action="{{ route('recruiter.billing.checkout') }}">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $planKey }}">
                        <div class="field">
                            <label for="interval-{{ $planKey }}">Facturation</label>
                            <select id="interval-{{ $planKey }}" name="interval">
                                <option value="monthly">Mensuelle</option>
                                <option value="yearly">Annuelle (2 mois offerts)</option>
                            </select>
                        </div>
                        <button class="btn full" type="submit" @disabled(!$stripeConfigured)>Choisir {{ $plan['name'] }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    @if($errors->any())
        <div class="hint" style="margin-top:20px">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    <p class="muted" style="margin-top:28px;font-size:13px">Les candidats ne paient jamais. Les données de l’entreprise et les candidatures ne sont pas supprimées en cas de changement de formule ; seules les créations dépassant les quotas sont bloquées.</p>
</div>
@endsection
