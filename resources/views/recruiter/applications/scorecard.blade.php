@extends('layouts.app')
@section('title','Scorecard candidat')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <h1 style="margin-top:14px">Scorecard de matching</h1>
    <p class="muted">{{ $item->candidateProfile->public_id }} · {{ $item->jobOffer->title }}</p>
    <div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap;margin:20px 0">
        <div style="font-size:42px;font-weight:800">{{ $scorecard->score }}<span style="font-size:18px">/100</span></div>
        <div><strong>Correspondance pondérée des critères évaluables</strong><p class="muted">Algorithme {{ $scorecard->algorithm_version }} · Calculé le {{ $scorecard->calculated_at->format('d/m/Y H:i') }}</p></div>
    </div>
    <p class="muted">Ce score est une aide à la lecture, pas une décision de recrutement. Aucun candidat n’est automatiquement écarté. Les critères non évaluables nécessitent une vérification humaine.</p>
    <h2>Détail des critères</h2>
    @forelse($scorecard->breakdown as $criterion)
        <div style="padding:14px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <strong>{{ $criterion['criterion'] }}</strong>
                <span>{{ ['matched'=>'Correspondance','missing'=>'Non renseigné / insuffisant','unverified'=>'À vérifier manuellement'][$criterion['status']] ?? $criterion['status'] }}</span>
            </div>
            <p class="muted">{{ ucfirst($criterion['category']) }} · {{ $criterion['importance'] }} · poids {{ $criterion['weight'] }}</p>
            <p>{{ $criterion['evidence'] }}</p>
        </div>
    @empty
        <p class="muted">Aucun critère n’a été défini pour cette offre. Ajoutez des exigences structurées pour obtenir une scorecard utile.</p>
    @endforelse
    @if($assessment)
        <h2>Évaluation linguistique</h2>
        <p class="muted">Statut : {{ $assessment->status }} · Anglais : {{ $assessment->english_level ?? 'Non évalué' }} · Langue maternelle : {{ $assessment->native_level ?? 'Non évalué' }}</p>
        <p>Quiz : {{ $assessment->quiz_score !== null ? $assessment->quiz_score . '%' : 'Non réalisé' }}</p>
        @foreach(($assessment->audio_paths ?? []) as $slot => $path)
            @if($path)
                <p>{{ str_replace('_', ' ', ucfirst($slot)) }} : <a href="{{ route('recruiter.assessments.audio', [$item->id, $slot]) }}">Écouter l’enregistrement</a></p>
            @endif
        @endforeach
        <p class="muted">Les niveaux sont des estimations indicatives, non des certifications.</p>
    @else
        <h2>Évaluation linguistique</h2><p class="muted">Aucune évaluation soumise pour ce candidat.</p>
    @endif
    <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">Retour aux candidatures</a>
</div>
@endsection
