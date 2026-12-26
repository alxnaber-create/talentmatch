@extends('layouts.app')
@section('title','Offres d’emploi')
@section('content')
<div class="card">
    <span class="pill">Espace candidat</span>
    <h1 style="margin-top:14px">Offres d'emploi</h1>
    <p class="muted">Découvrez les opportunités publiées par les entreprises vérifiées de TalentMatch.</p>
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
