@extends('layouts.app')
@section('title','Candidatures reçues')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span><h1 style="margin-top:14px">Candidatures reçues</h1>
    <p class="muted">Les candidats sont présentés sous identifiant pseudonymisé. Les coordonnées et CV originaux ne sont pas affichés ici.</p>

    <form method="GET" action="{{ route('recruiter.applications.index') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;padding:18px 0">
        <div class="field"><label for="q">Identifiant candidat</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="80" placeholder="Saisir un identifiant"></div>
        <div class="field"><label for="status">Statut</label><select id="status" name="status"><option value="">Tous les statuts</option>@foreach(['submitted'=>'Nouvelle','under_review'=>'En examen','shortlisted'=>'Présélectionnée','rejected'=>'Refusée','hired'=>'Recrutée'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['status'] ?? '')===$value)>{{ $label }}</option>@endforeach</select></div>
        <div class="field"><label for="offer">Offre</label><select id="offer" name="offer"><option value="">Toutes les offres</option>@foreach($offers as $offer)<option value="{{ $offer->id }}" @selected((string)($filters['offer'] ?? '')===(string)$offer->id)>{{ $offer->title }}</option>@endforeach</select></div>
        <div class="field"><label for="assessment">Évaluation linguistique</label><select id="assessment" name="assessment"><option value="">Tous les états</option>
            <option value="audio_pending" @selected(($filters['assessment'] ?? '')==='audio_pending')>Audios en attente</option>
            <option value="audio_submitted" @selected(($filters['assessment'] ?? '')==='audio_submitted')>Audios soumis</option>
            <option value="quiz_pending" @selected(($filters['assessment'] ?? '')==='quiz_pending')>Quiz en attente</option>
            <option value="quiz_completed" @selected(($filters['assessment'] ?? '')==='quiz_completed')>Quiz terminé</option>
            <option value="review_pending" @selected(($filters['assessment'] ?? '')==='review_pending')>Revue humaine à faire</option>
            <option value="review_completed" @selected(($filters['assessment'] ?? '')==='review_completed')>Revue humaine effectuée</option>
        </select></div>
        <div style="display:flex;gap:8px;align-items:end"><button class="btn" type="submit">Filtrer</button><a class="btn btn-secondary" href="{{ route('recruiter.applications.index') }}">Réinitialiser</a></div>
    </form>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    <p class="muted">{{ $applications->total() }} candidature(s) correspondant aux filtres.</p>
    @forelse($applications as $application)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
                <div><h2>{{ $application->candidateProfile?->public_id ?? 'Candidat' }}</h2><p class="muted">{{ $application->jobOffer?->title }} · {{ $application->candidateProfile?->native_language ? strtoupper($application->candidateProfile->native_language) : '' }}</p></div>
                <strong>{{ ['submitted'=>'Nouvelle','under_review'=>'En examen','shortlisted'=>'Présélectionnée','rejected'=>'Refusée','hired'=>'Recrutée','withdrawn'=>'Retirée'][$application->status] ?? $application->status }}</strong>
            </div>
            @if($application->candidateProfile)
                @if(! $application->withdrawn_at && $application->status !== 'withdrawn' && $application->cvPublications?->isNotEmpty())
                    <p style="margin-top:10px"><a class="btn btn-secondary" href="{{ route('recruiter.applications.cv', $application->id) }}">Télécharger le CV anonymisé validé</a></p>
                @endif
                @if(! $application->withdrawn_at && $application->status !== 'withdrawn')
                    <p style="margin-top:10px"><a class="btn btn-secondary" href="{{ route('recruiter.applications.scorecard', $application->id) }}">Voir la scorecard de matching</a></p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
                        <form method="post" action="{{ route('recruiter.applications.interest', $application->id) }}">@csrf<button class="btn btn-secondary" type="submit">Ce profil m’intéresse</button></form>
                        <a class="btn btn-secondary" href="{{ route('recruiter.applications.cv-original', $application->id) }}">Télécharger le CV original (si autorisé)</a>
                    </div>
                @endif
                <form method="post" action="{{ route('recruiter.applications.status',$application->id) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:12px">@csrf @method('PATCH')
                    <div class="field"><label>Faire évoluer le statut</label><select name="status" required><option value="under_review">En cours d’examen</option><option value="shortlisted">Présélectionner</option><option value="rejected">Ne pas retenir</option><option value="hired">Recruté</option></select></div>
                    <div class="field" style="flex:1;min-width:220px"><label>Note interne facultative</label><input name="note" maxlength="1000" placeholder="Commentaire interne"></div>
                    <button class="btn" type="submit">Enregistrer</button>
                </form>
            @else
                <p class="muted" style="margin-top:12px">Candidature anonymisée à la demande du candidat. L’historique de recrutement est conservé sans lien vers son profil et sans accès à ses documents.</p>
            @endif
        </div>
    @empty
        <p class="muted">Aucune candidature reçue pour le moment.</p>
    @endforelse
    <div style="margin-top:18px">{{ $applications->links() }}</div>
</div>
@endsection
