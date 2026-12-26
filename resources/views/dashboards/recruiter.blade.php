@extends('layouts.app')
@section('title','Espace recruteur')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur</span>
    <h1 style="margin-top:14px">Bienvenue, {{ auth()->user()->name }}</h1>
    <p class="muted">Gérez les offres et les recrutements de votre entreprise depuis cet espace.</p>
    <div class="grid" style="margin:24px 0">
        <div><p class="muted">Entreprise</p><h2>{{ $company?->name ?? 'Aucune entreprise associée' }}</h2></div>
        <div><p class="muted">Statut de vérification</p><h2>{{ $company?->status ?? 'À vérifier' }}</h2></div>
    </div>
    @if($company && $company->status === 'verified')
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:22px">
            <a class="btn" href="{{ route('recruiter.offers.create') }}">+ Créer une offre</a>
            <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">Gérer mes offres</a>
            <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">Candidatures reçues</a>
            @php($teamMembership = auth()->user()->companyMemberships()->where('company_id', $company->id)->where('status', 'active')->first())
            @if($teamMembership && in_array($teamMembership->role, ['owner', 'admin'], true))
                <a class="btn secondary" href="{{ route('recruiter.team.index') }}">Gérer l’équipe</a>
            @endif
        </div>
        <p class="hint" style="margin-top:18px">Les nouvelles offres sont enregistrées en brouillon. Leur publication sera soumise aux règles de modération TalentMatch.</p>
    @else
        <p class="hint">Votre entreprise doit être vérifiée par TalentMatch avant de pouvoir créer des offres.</p>
    @endif

    @if($company && $company->status === 'verified')
        <p style="margin-top:18px"><a class="btn secondary" href="{{ route('recruiter.billing.index') }}">Abonnement et facturation</a></p>
        <div style="border-top:1px solid #e4e8f0;margin-top:28px;padding-top:22px">
            <h2>Suivi des évaluations linguistiques</h2>
            <p class="muted">Vue limitée aux candidatures actives de votre entreprise. Les évaluations orales restent à apprécier par un recruteur humain.</p>
            <div class="grid" style="margin:18px 0">
                <div class="card"><p class="muted">Candidatures actives</p><h2>{{ $assessmentStats['applications'] }}</h2></div>
                <div class="card"><p class="muted">Six audios soumis</p><h2>{{ $assessmentStats['audio_submitted'] }}</h2></div>
                <div class="card"><p class="muted">Quiz terminés</p><h2>{{ $assessmentStats['quiz_completed'] }}</h2></div>
                <div class="card"><p class="muted">Revues humaines</p><h2>{{ $assessmentStats['reviews'] }}</h2></div>
            </div>
            <h3>Candidatures récentes</h3>
            @forelse($assessmentRows as $row)
                <div style="padding:14px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap">
                    <div>
                        <strong>{{ $row->public_id }}</strong> · {{ $row->offer_title }}
                        <p class="muted" style="margin:4px 0">
                            Audios : {{ $row->audio_submitted_at ? 'soumis' : 'en attente' }} ·
                            Quiz : {{ $row->quiz_completed_at ? ($row->quiz_score . '%') : 'en attente' }} ·
                            Revue humaine : {{ $row->review_id ? 'effectuée' : 'à effectuer' }}
                        </p>
                        @if($row->english_level || $row->native_level)
                            <p class="muted" style="margin:4px 0">Niveaux indicatifs du quiz : anglais {{ $row->english_level ?? '—' }} · langue maternelle {{ $row->native_level ?? '—' }}</p>
                        @endif
                    </div>
                    <a class="btn btn-secondary" href="{{ route('recruiter.applications.scorecard', $row->application_id) }}">Ouvrir la scorecard</a>
                </div>
            @empty
                <p class="muted">Aucune candidature à suivre pour le moment.</p>
            @endforelse
            <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">Toutes les candidatures</a>
        </div>
    @endif
</div>
@endsection
