@extends('layouts.app')
@section('title','Connexion')
@section('content')
<div class="card narrow"><h1>Connexion</h1><p class="muted">Accédez à votre espace TalentMatch.</p>
@if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('login.store') }}">@csrf<div class="field"><label>Adresse e-mail</label><input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div><div class="field"><label>Mot de passe</label><input type="password" name="password" required autocomplete="current-password"></div><div class="field check"><input type="checkbox" name="remember" id="remember"><label for="remember">Se souvenir de moi</label></div><button class="btn full" type="submit">Se connecter</button></form><p class="hint">Pas encore de compte ? <a href="{{ route('register.candidate') }}">Candidat</a> · <a href="{{ route('register.recruiter') }}">Recruteur</a></p></div>
@endsection