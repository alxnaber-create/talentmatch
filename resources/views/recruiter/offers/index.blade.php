@extends('layouts.app')
@section('title','Mes offres')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin:14px 0">
        <div><h1>Mes offres d'emploi</h1><p class="muted">Gérez vos offres et suivez leur validation.</p></div>
        <a class="btn" href="{{ route('recruiter.offers.create') }}">+ Créer une offre</a>
    </div>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318;padding:12px;border-radius:8px;margin:12px 0">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @forelse($offers as $offer)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
                <div><h2>{{ $offer->title }}</h2><p class="muted">{{ $offer->city ?: 'Lieu non précisé' }} · {{ ['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'][$offer->contract_type] ?? 'Contrat non précisé' }}</p></div>
                <span class="pill">{{ ['draft'=>'Brouillon','pending_review'=>'En attente de validation','published'=>'Publiée','paused'=>'Suspendue','closed'=>'Clôturée','rejected'=>'Refusée'][$offer->status] ?? $offer->status }}</span>
            </div>
            <p class="muted">Créée le {{ $offer->created_at->format('d/m/Y') }} · Expire le {{ $offer->expires_at?->format('d/m/Y') ?? 'Non définie' }}</p>
            @if($offer->status === 'rejected')<p style="color:#b42318">Votre offre a été refusée. Vous pouvez la modifier puis la soumettre à nouveau.</p>@endif
            @if(in_array($offer->status,['draft','rejected'],true))
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
                    <a class="btn secondary" href="{{ route('recruiter.offers.preview',$offer->id) }}">Prévisualiser</a>
                    <a class="btn secondary" href="{{ route('recruiter.offers.edit',$offer->id) }}">Modifier</a>
                    <form method="post" action="{{ route('recruiter.offers.submit',$offer->id) }}" onsubmit="return confirm('Soumettre cette offre à TalentMatch pour validation ?')">@csrf<button class="btn" type="submit">Soumettre pour validation</button></form>
                </div>
            @elseif($offer->status === 'pending_review')
                <p class="muted">Votre offre est en cours de vérification par l'équipe TalentMatch.</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
                    <a class="btn secondary" href="{{ route('recruiter.offers.preview',$offer->id) }}">Prévisualiser</a>
                    <form method="post" action="{{ route('recruiter.offers.cancel-review',$offer->id) }}" onsubmit="return confirm('Annuler la demande de validation ? L’offre repassera en brouillon et ne sera pas publiée.')">
                        @csrf
                        <button class="btn secondary" type="submit" style="color:#b42318">Annuler la demande de validation</button>
                    </form>
                </div>
            @elseif($offer->status === 'published')
                <p style="color:#027a48">Votre offre est visible dans l'espace candidat.</p>
            @endif
        </div>
    @empty
        <p class="muted">Vous n'avez pas encore créé d'offre.</p>
    @endforelse
    <div style="margin-top:18px">{{ $offers->links() }}</div>
</div>
@endsection
