@extends('layouts.app')
@section('title','Vérification de l’adresse e-mail')
@section('content')
<div class="card narrow">
    <span class="pill">Sécurité du compte</span>
    <h1 style="margin-top:14px">Vérifiez votre adresse e-mail</h1>
    <p class="muted">Avant d'accéder à votre espace TalentMatch, confirmez votre adresse e-mail en cliquant sur le lien que nous vous envoyons.</p>
    @if (session('status') === 'verification-link-sent')
        <div class="alert">Un nouveau lien de vérification vient d'être envoyé.</div>
    @endif
    <form method="post" action="{{ route('verification.send') }}">@csrf
        <button class="btn full" type="submit">Renvoyer le lien de vérification</button>
    </form>
    <form method="post" action="{{ route('logout') }}" style="margin-top:14px">@csrf
        <button class="btn secondary full" type="submit">Déconnexion</button>
    </form>
</div>
@endsection
