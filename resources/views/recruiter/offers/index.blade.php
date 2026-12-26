@extends('layouts.app')
@section('title','Mes offres')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin:14px 0">
        <div><h1>Mes offres d'emploi</h1><p class="muted">Gérez les offres de votre entreprise.</p></div>
        <a class="btn" href="{{ route('recruiter.offers.create') }}">+ Créer une offre</a>
    </div>
    @forelse($offers as $offer)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
                <div><h2>{{ $offer->title }}</h2><p class="muted">{{ $offer->city ?: 'Lieu non précisé' }} · {{ $offer->contract_type ?: 'Contrat non précisé' }}</p></div>
                <span class="pill">{{ ['draft'=>'Brouillon','published'=>'Publiée','paused'=>'Suspendue','closed'=>'Clôturée','rejected'=>'Refusée'][$offer->status] ?? $offer->status }}</span>
            </div>
            <p class="muted">Créée le {{ $offer->created_at->format('d/m/Y') }}</p>
        </div>
    @empty
        <p class="muted">Vous n'avez pas encore créé d'offre.</p>
    @endforelse
    <div style="margin-top:18px">{{ $offers->links() }}</div>
</div>
@endsection
