@extends('layouts.app')
@section('title','Accepter une invitation')
@section('content')
<div class="card narrow">
    <span class="pill">Invitation TalentMatch</span>
    <h1 style="margin-top:14px">Rejoindre {{ $invitation->company->name }}</h1>
    <p class="muted">Vous êtes invité avec le rôle : <strong>{{ $invitation->role }}</strong>. L’accès sera limité aux données de cette entreprise.</p>
    <form method="POST" action="{{ route('recruiter.team.accept', $token) }}">@csrf
        <button class="btn" type="submit">Accepter l’invitation</button>
    </form>
</div>
@endsection
