@extends('layouts.app')
@section('title','Prévisualisation · '.$offer->title)
@section('content')
<div class="card">
    <span class="pill">Prévisualisation privée · {{ $company->name }}</span>
    <h1 style="margin-top:14px">{{ $offer->title }}</h1>
    <p class="muted">{{ $company->name }} · {{ $offer->city ?: 'Lieu non précisé' }} · {{ $offer->country_code }}</p>
    <p class="muted">{{ ['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'][$offer->contract_type] ?? 'Contrat non précisé' }} · {{ ['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'][$offer->workplace_type] ?? 'Mode de travail non précisé' }}</p>
    <p class="muted">Date limite : {{ $offer->expires_at?->format('d/m/Y') ?? 'Non précisée' }}</p>
    <div style="white-space:pre-line;line-height:1.7;margin:24px 0">{{ $offer->description }}</div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        @if(in_array($offer->status,['draft','rejected'],true))
            <a class="btn secondary" href="{{ route('recruiter.offers.edit',$offer->id) }}">Modifier</a>
            <form method="post" action="{{ route('recruiter.offers.submit',$offer->id) }}">@csrf<button class="btn" type="submit">Soumettre pour validation</button></form>
        @endif
        <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">Retour à mes offres</a>
    </div>
</div>
@endsection
