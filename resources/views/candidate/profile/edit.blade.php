@extends('layouts.app')
@section('title','Mon profil candidat')
@section('content')
<div class="card">
    <span class="pill">Espace candidat · {{ $profile->public_id }}</span>
    <h1 style="margin-top:14px">Mon profil professionnel</h1>
    <p class="muted">Ne saisissez pas vos nom, prénom, e-mail ou téléphone dans les champs publics. Votre profil est présenté aux recruteurs sous identifiant pseudonymisé.</p>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318;padding:12px;border-radius:8px;margin:12px 0">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('candidate.profile.update') }}">@csrf @method('PUT')
        <div class="field"><label for="headline">Titre professionnel</label><input id="headline" name="headline" maxlength="180" value="{{ old('headline',$profile->headline) }}" placeholder="Ex. Conseiller clientèle francophone"></div>
        <div class="field"><label for="summary">Présentation professionnelle</label><textarea id="summary" name="summary" rows="6" maxlength="5000" style="width:100%;padding:12px;border:1px solid #cfd6e2;border-radius:9px;font:inherit">{{ old('summary',$profile->summary) }}</textarea></div>
        <h2>Compétences et expérience</h2>
        <div class="field"><label for="skills_text">Compétences (séparées par des virgules)</label><input id="skills_text" name="skills_text" maxlength="3000" value="{{ old('skills_text', implode(', ', $profile->skills ?? [])) }}" placeholder="Excel, Salesforce, Service client"></div>
        <div class="field"><label for="years_experience">Expérience professionnelle totale (années)</label><input id="years_experience" name="years_experience" type="number" min="0" max="60" value="{{ old('years_experience',$profile->years_experience) }}"></div>
        <div class="field"><label for="languages_text">Langues et niveaux CECRL (format : fr:C2, en:B2)</label><input id="languages_text" name="languages_text" maxlength="500" value="{{ old('languages_text', collect($profile->languages ?? [])->map(fn($l) => ($l['code'] ?? '').':'.($l['level'] ?? ''))->implode(', ')) }}" placeholder="fr:C2, en:B2, de:B1"></div>
        <p class="muted">Les niveaux et compétences sont déclaratifs. TalentMatch ne les certifie pas ; le recruteur doit les vérifier pendant le processus.</p>
        <div class="grid">
            <div class="field"><label for="city">Ville</label><input id="city" name="city" maxlength="120" value="{{ old('city',$profile->city) }}"></div>
            <div class="field"><label for="country_code">Pays (code ISO)</label><input id="country_code" name="country_code" maxlength="2" value="{{ old('country_code',$profile->country_code) }}"></div>
            <div class="field"><label for="availability">Disponibilité</label><select id="availability" name="availability"><option value="">Non renseignée</option><option value="immediate" @selected(old('availability',$profile->availability)==='immediate')>Immédiate</option><option value="within_2_weeks" @selected(old('availability',$profile->availability)==='within_2_weeks')>Sous 2 semaines</option><option value="within_1_month" @selected(old('availability',$profile->availability)==='within_1_month')>Sous un mois</option><option value="not_available" @selected(old('availability',$profile->availability)==='not_available')>Pas disponible actuellement</option></select></div>
        </div>
        <button class="btn" type="submit">Enregistrer mon profil</button>
        <a class="btn secondary" href="{{ route('candidate.dashboard') }}">Retour</a>
    </form>
</div>
@endsection
