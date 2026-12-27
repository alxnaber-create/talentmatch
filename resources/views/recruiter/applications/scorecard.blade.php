@extends('layouts.app')
@section('title','Scorecard candidat')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <h1 style="margin-top:14px">Scorecard de matching</h1>
    <p class="muted">{{ $item->candidateProfile->public_id }} · {{ $item->jobOffer->title }}</p>
    @php
        $scorecardBreakdown = collect($scorecard->breakdown ?? []);
        $evaluatedCriteria = $scorecardBreakdown->where('status', '!=', 'unverified')->count();
        $totalCriteria = $scorecardBreakdown->count();
        $coveragePercent = $totalCriteria > 0 ? (int) round(($evaluatedCriteria / $totalCriteria) * 100) : 0;
    @endphp
    <div style="display:flex;align-items:center;gap:18px;flex-wrap:wrap;margin:20px 0">
        <div style="font-size:42px;font-weight:800">{{ $scorecard->score }}<span style="font-size:18px">/100</span></div>
        <div><strong>Correspondance pondérée des critères évaluables</strong><p class="muted">Algorithme {{ $scorecard->algorithm_version }} · Calculé le {{ $scorecard->calculated_at->format('d/m/Y H:i') }}</p></div>
    </div>
    <p class="muted">Ce score est une aide à la lecture, pas une décision de recrutement. Aucun candidat n’est automatiquement écarté. Les critères non évaluables nécessitent une vérification humaine.</p>
    <div class="hint" style="border:1px solid #e4e8f0;border-radius:10px;padding:12px 14px;margin:12px 0 20px">
        <strong>Couverture de l’évaluation : {{ $evaluatedCriteria }} / {{ $totalCriteria }} critères ({{ $coveragePercent }} %).</strong>
        <p style="margin:5px 0 0">Les critères non vérifiables automatiquement sont exclus du calcul du score. Un score élevé avec une couverture faible ne doit pas être interprété comme une forte adéquation globale. Vérifiez les critères restants manuellement.</p>
    </div>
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
        <p class="muted">Les niveaux automatiques sont des estimations indicatives, non des certifications. Écoutez les extraits avant de renseigner votre appréciation humaine.</p>

        <h3>Grille de revue orale humaine</h3>
        @if($languageReview)
            <p class="muted">Dernière revue : {{ $languageReview->reviewed_at->format('d/m/Y H:i') }} · Note moyenne : {{ number_format(collect([$languageReview->fluency_score, $languageReview->pronunciation_score, $languageReview->vocabulary_score, $languageReview->grammar_score, $languageReview->comprehension_score])->avg(), 1) }}/5</p>
        @else
            <p class="muted">Aucune appréciation humaine enregistrée pour cette candidature.</p>
        @endif
        <form method="POST" action="{{ route('recruiter.assessments.review', $item->id) }}">
            @csrf
            @foreach(['fluency_score'=>'Fluidité','pronunciation_score'=>'Prononciation et intelligibilité','vocabulary_score'=>'Richesse et précision du vocabulaire','grammar_score'=>'Correction grammaticale','comprehension_score'=>'Compréhension et pertinence des réponses'] as $field=>$label)
                <label style="display:block;margin:12px 0"><strong>{{ $label }}</strong>
                    <select name="{{ $field }}" required>
                        <option value="">Choisir une note sur 5</option>
                        @for($score=1;$score<=5;$score++)
                            <option value="{{ $score }}" @selected((string)old($field, $languageReview?->{$field}) === (string)$score)>{{ $score }} / 5</option>
                        @endfor
                    </select>
                </label>
            @endforeach
            <label style="display:block;margin:12px 0"><strong>Niveau d’anglais observé</strong>
                <select name="english_level"><option value="">Non estimé</option>@foreach(['A1','A2','B1','B2','C1','C2'] as $level)<option value="{{ $level }}" @selected(old('english_level', $languageReview?->english_level)===$level)>{{ $level }}</option>@endforeach</select>
            </label>
            <label style="display:block;margin:12px 0"><strong>Niveau langue maternelle observé</strong>
                <select name="native_level"><option value="">Non estimé</option>@foreach(['A1','A2','B1','B2','C1','C2'] as $level)<option value="{{ $level }}" @selected(old('native_level', $languageReview?->native_level)===$level)>{{ $level }}</option>@endforeach</select>
            </label>
            <label style="display:block;margin:12px 0"><strong>Observations factuelles</strong>
                <textarea name="evidence_notes" rows="4" maxlength="3000">{{ old('evidence_notes', $languageReview?->evidence_notes) }}</textarea>
            </label>
            <button class="btn" type="submit">Enregistrer la revue humaine</button>
        </form>

    @else
        <h2>Évaluation linguistique</h2><p class="muted">Aucune évaluation soumise pour ce candidat.</p>
    @endif
    <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">Retour aux candidatures</a>
</div>
@endsection
