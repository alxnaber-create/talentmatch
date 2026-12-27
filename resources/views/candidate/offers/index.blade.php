@extends('layouts.app')
@section('title','Offres d’emploi')
@section('content')
<div class="card">
    <span class="pill">Espace candidat</span>
    <h1 style="margin-top:14px">Offres d'emploi</h1>
    <p class="muted">Découvrez les opportunités publiées par les entreprises vérifiées de Linktence. Recherchez par poste, entreprise ou lieu et affinez les résultats.</p>
    <form method="GET" action="{{ route('candidate.offers.index') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(190px,100%),1fr));gap:12px;padding:18px 0">
        <div class="field"><label for="q">Poste, entreprise ou lieu</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Ex. support français, Sofia"></div>
        <div class="field"><label for="contract_type">Type de contrat</label><select id="contract_type" name="contract_type"><option value="">Tous les contrats</option>@foreach(['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['contract_type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="field"><label for="workplace_type">Mode de travail</label><select id="workplace_type" name="workplace_type"><option value="">Tous les modes</option>@foreach(['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['workplace_type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="field"><label for="country">Pays (code ISO)</label><input id="country" name="country" value="{{ $filters['country'] ?? '' }}" maxlength="2" minlength="2" placeholder="FR, DE, BG"></div>
        <div style="display:flex;gap:8px;align-items:end;flex-wrap:wrap"><button class="btn" type="submit">Rechercher</button><a class="btn secondary" href="{{ route('candidate.offers.index') }}">Réinitialiser</a></div>
    </form>
    <p class="muted">{{ $offers->total() }} offre(s) trouvée(s).</p>
    @forelse($offers as $offer)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <h2>{{ $offer->title }}</h2>
            <p class="muted">{{ $offer->company?->name }} · {{ $offer->city ?: 'Lieu non précisé' }} · {{ $offer->country_code }}</p>
            <p class="muted">{{ ['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'][$offer->contract_type] ?? 'Contrat non précisé' }} · {{ ['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'][$offer->workplace_type] ?? 'Mode de travail non précisé' }}</p>
            <a class="btn secondary" href="{{ route('candidate.offers.show',$offer->id) }}">Voir l'offre</a>
        </div>
    @empty
        <p class="muted">Aucune offre publiée pour le moment. Revenez bientôt.</p>
    @endforelse
    <div style="margin-top:18px">{{ $offers->links() }}</div>
</div>
@endsection
