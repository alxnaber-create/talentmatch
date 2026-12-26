@extends('layouts.app')
@section('title','Gestion de l’équipe')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <h1 style="margin-top:14px">Gestion de l’équipe</h1>
    <p class="muted">Invitez des collaborateurs disposant déjà d’un compte recruteur TalentMatch vérifié. Chaque membre n’accède qu’aux données de cette entreprise.</p>
    @if(session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:#fff1f0;color:#b42318">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <h2>Inviter un collaborateur</h2>
    <form method="POST" action="{{ route('recruiter.team.invite') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:end">
        @csrf
        <div class="field"><label for="email">Adresse e-mail du compte recruteur</label><input id="email" name="email" type="email" required value="{{ old('email') }}"></div>
        <div class="field"><label for="role">Rôle</label><select id="role" name="role" required><option value="recruiter">Recruteur — gérer les offres et candidatures</option><option value="admin">Administrateur — gérer aussi l’équipe</option></select></div>
        <button class="btn" type="submit">Envoyer l’invitation</button>
    </form>
    <p class="muted">Les invitations expirent après 7 jours. L’acceptation exige une connexion avec l’adresse invitée et un e-mail vérifié.</p>

    <h2 style="margin-top:30px">Membres actifs ({{ $members->count() }})</h2>
    @foreach($members as $member)
        <div style="padding:14px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:center">
            <div><strong>{{ $member->user->name }}</strong><p class="muted">{{ $member->user->email }} · {{ $member->role }}</p></div>
            @if($member->role !== 'owner')
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <form method="POST" action="{{ route('recruiter.team.role', $member->id) }}">@csrf @method('PATCH')
                        <select name="role"><option value="recruiter" @selected($member->role==='recruiter')>Recruteur</option><option value="admin" @selected($member->role==='admin')>Administrateur</option></select>
                        <button class="btn secondary" type="submit">Modifier le rôle</button>
                    </form>
                    <form method="POST" action="{{ route('recruiter.team.remove', $member->id) }}" onsubmit="return confirm('Désactiver l’accès de ce collaborateur ?')">@csrf @method('DELETE')<button class="btn secondary" type="submit">Désactiver</button></form>
                </div>
            @else
                <span class="pill">Propriétaire</span>
            @endif
        </div>
    @endforeach

    <h2 style="margin-top:30px">Invitations</h2>
    @forelse($invitations as $invitation)
        <div style="padding:12px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:center">
            <div>
                <strong>{{ $invitation->email }}</strong>
                <p class="muted">{{ $invitation->role }} ·
                    @if($invitation->expires_at->isPast())
                        <span style="color:#b42318">Expirée le {{ $invitation->expires_at->format('d/m/Y H:i') }}</span>
                    @else
                        Expire le {{ $invitation->expires_at->format('d/m/Y H:i') }}
                    @endif
                </p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <form method="POST" action="{{ route('recruiter.team.invitation.resend', $invitation->id) }}">@csrf
                    <button class="btn secondary" type="submit">Renvoyer / renouveler</button>
                </form>
                <form method="POST" action="{{ route('recruiter.team.invitation.revoke', $invitation->id) }}" onsubmit="return confirm('Révoquer cette invitation ?')">@csrf @method('DELETE')
                    <button class="btn secondary" type="submit">Révoquer</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Aucune invitation en attente.</p>
    @endforelse
    <a class="btn secondary" href="{{ route('recruiter.dashboard') }}">Retour au tableau de bord</a>
</div>
@endsection
