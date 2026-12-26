@extends('layouts.app')
@section('title',$offer->title)
@section('content')
<div class="card">
    <span class="pill">Offre publiée</span>
    <h1 style="margin-top:14px">{{ $offer->title }}</h1>
    <p class="muted">{{ $offer->company?->name }} · {{ $offer->city ?: 'Lieu non précisé' }} · {{ $offer->country_code }}</p>
    <p class="muted">{{ ['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'][$offer->contract_type] ?? 'Contrat non précisé' }} · {{ ['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'][$offer->workplace_type] ?? 'Mode de travail non précisé' }}</p>
    <p class="muted">Date limite : {{ $offer->expires_at?->format('d/m/Y') ?? 'Non précisée' }}</p>
    <div style="white-space:pre-line;line-height:1.7;margin:24px 0">{{ $offer->description }}</div>
    @if($hasApplied)
        <p class="hint">Vous avez déjà postulé à cette offre.</p>
        <a class="btn secondary" href="{{ route('candidate.applications.index') }}">Suivre ma candidature</a>
    @else
        <form method="post" action="{{ route('candidate.applications.store',$offer->id) }}" onsubmit="return confirm('Confirmer l’envoi de votre candidature ?')">
            @csrf
            <button class="btn" type="submit">Postuler à cette offre</button>
        </form>
    @endif
    <a class="btn secondary" href="{{ route('candidate.offers.index') }}">Retour aux offres</a>
</div>
@endsection
