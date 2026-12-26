@extends('layouts.app')
@section('title','Créer une offre')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <h1 style="margin-top:14px">Créer une offre d'emploi</h1>
    <p class="muted">L'offre est d'abord enregistrée en brouillon. La publication sera ouverte après validation du processus de modération.</p>
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('recruiter.offers.store') }}">
        @csrf
        <div class="field"><label for="title">Intitulé du poste *</label><input id="title" name="title" required maxlength="180" value="{{ old('title') }}" placeholder="Conseiller clientèle francophone"></div>
        <div class="grid">
            <div class="field"><label for="contract_type">Type de contrat</label><select id="contract_type" name="contract_type"><option value="">Sélectionner</option><option value="permanent">CDI</option><option value="fixed_term">CDD</option><option value="temporary">Intérim</option><option value="internship">Stage</option><option value="freelance">Freelance</option></select></div>
            <div class="field"><label for="workplace_type">Mode de travail</label><select id="workplace_type" name="workplace_type"><option value="">Sélectionner</option><option value="onsite">Sur site</option><option value="hybrid">Hybride</option><option value="remote">Télétravail</option></select></div>
            <div class="field"><label for="city">Ville</label><input id="city" name="city" value="{{ old('city') }}" placeholder="Sofia"></div>
            <div class="field"><label for="country_code">Pays (code ISO à 2 lettres)</label><input id="country_code" name="country_code" maxlength="2" value="{{ old('country_code', $company->country_code) }}" placeholder="BG"></div>
            <div class="field"><label for="expires_at">Date limite de candidature</label><input id="expires_at" type="date" name="expires_at" min="{{ now()->addDay()->toDateString() }}" value="{{ old('expires_at') }}"></div>
        </div>
        <div class="field"><label for="description">Description du poste *</label><textarea id="description" name="description" required minlength="40" maxlength="20000" rows="9" style="width:100%;padding:12px;border:1px solid #cfd6e2;border-radius:9px;font:inherit">{{ old('description') }}</textarea><p class="muted">Minimum 40 caractères. Décrivez les missions, compétences et conditions.</p></div>
        @include('recruiter.offers._requirements')
        <button class="btn" type="submit">Enregistrer le brouillon</button>
        <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">Annuler</a>
    </form>
</div>
@endsection
