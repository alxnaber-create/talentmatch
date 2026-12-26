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
        </div>
        <p class="hint" style="margin-top:18px">Les nouvelles offres sont enregistrées en brouillon. Leur publication sera soumise aux règles de modération TalentMatch.</p>
    @else
        <p class="hint">Votre entreprise doit être vérifiée par TalentMatch avant de pouvoir créer des offres.</p>
    @endif
</div>
@endsection
