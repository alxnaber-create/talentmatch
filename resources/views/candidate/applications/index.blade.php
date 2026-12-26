@extends('layouts.app')
@section('title','Mes candidatures')
@section('content')
<div class="card">
    <span class="pill">Espace candidat</span><h1 style="margin-top:14px">Mes candidatures</h1>
    <p class="muted">Suivez l’avancement de vos démarches. Votre identité reste masquée dans l’espace recruteur.</p>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @forelse($applications as $application)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <h2>{{ $application->jobOffer?->title ?? 'Offre indisponible' }}</h2>
            <p class="muted">{{ $application->jobOffer?->company?->name }} · {{ $application->jobOffer?->city }}</p>
            <p><strong>{{ ['submitted'=>'Envoyée','under_review'=>'En cours d’examen','shortlisted'=>'Présélectionnée','rejected'=>'Non retenue','hired'=>'Recrutement finalisé','withdrawn'=>'Retirée'][$application->status] ?? $application->status }}</strong></p>
            <p class="muted">Envoyée le {{ $application->submitted_at?->format('d/m/Y à H:i') ?? '—' }}</p>
            @if(in_array($application->status,['submitted','under_review'],true))
                <form method="post" action="{{ route('candidate.applications.withdraw',$application->id) }}" onsubmit="return confirm('Retirer définitivement cette candidature ?')">@csrf<button class="btn secondary" type="submit">Retirer ma candidature</button></form>
            @endif
        </div>
    @empty
        <p class="muted">Vous n'avez pas encore envoyé de candidature.</p>
        <a class="btn" href="{{ route('candidate.offers.index') }}">Parcourir les offres</a>
    @endforelse
    <div style="margin-top:18px">{{ $applications->links() }}</div>
</div>
@endsection
