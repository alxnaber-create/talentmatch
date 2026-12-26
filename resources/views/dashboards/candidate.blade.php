@extends('layouts.app')
@section('title','Espace candidat')
@section('content')
<div class="card"><span class="pill">Espace candidat</span><h1 style="margin-top:14px">Bienvenue sur TalentMatch</h1><p class="muted">Votre profil est créé. Complétez-le progressivement avant de postuler.</p><div class="grid"><div><p class="muted">Identifiant candidat</p><h2>{{ $profile?->public_id ?? 'À configurer' }}</h2></div><div><p class="muted">Langue maternelle</p><h2>{{ strtoupper($profile?->native_language ?? '—') }}</h2></div><div><p class="muted">Visibilité du profil</p><h2>{{ $profile?->visibility ?? 'private' }}</h2></div></div><p class="hint">Votre CV original est conservé dans un espace privé. Il n’est jamais exposé aux recruteurs tant que son anonymisation et les autorisations nécessaires ne sont pas validées.</p><div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px"><a class="btn" href="{{ route('candidate.offers.index') }}">Consulter les offres d'emploi</a><a class="btn secondary" href="{{ route('candidate.applications.index') }}">Mes candidatures</a><a class="btn secondary" href="{{ route('candidate.profile.edit') }}">Compléter mon profil</a><a class="btn secondary" href="{{ route('candidate.documents.index') }}">Gérer mon CV</a><a class="btn secondary" href="{{ route('candidate.assessments.language') }}">Évaluation linguistique</a></div><section style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border, #e5e7eb)">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div>
            <h2 style="margin:0">Notifications</h2>
            <p class="muted" style="margin:6px 0 0">{{ $unreadNotificationCount }} notification(s) non lue(s)</p>
        </div>
        <a class="btn secondary" href="{{ route('candidate.notifications.index') }}">Toutes mes notifications</a>
    </div>
    @forelse($notifications as $notification)
        <div style="padding:12px 0;border-bottom:1px solid var(--border, #e5e7eb)">
            <strong>{{ $notification->title }}</strong>
            @if(!$notification->read_at)<span class="pill" style="margin-left:8px">Nouvelle</span>@endif
            <p style="margin:6px 0">{{ $notification->body }}</p>
            <p class="muted" style="margin:0;font-size:13px">{{ $notification->created_at?->format('d/m/Y à H:i') }}</p>
        </div>
    @empty
        <p class="muted" style="margin-top:12px">Aucune notification pour le moment.</p>
    @endforelse
</section>
<form method="post" action="{{ route('candidate.privacy.withdraw-cv-sharing') }}" style="margin-top:18px">@csrf<button class="btn secondary" type="submit">Retirer mon autorisation de partage du CV original</button><p class="hint">Le retrait bloque les nouveaux accès et révoque les accès actifs dans TalentMatch. Il ne permet pas de récupérer les copies déjà téléchargées.</p></form>
</div>
@endsection
