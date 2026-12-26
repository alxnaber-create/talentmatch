@extends('layouts.app')
@section('title','Espace recruteur')
@section('content')
<div class="card"><span class="pill">Espace recruteur</span><h1 style="margin-top:14px">Bienvenue, {{ auth()->user()->name }}</h1><p class="muted">Votre espace entreprise TalentMatch est initialisé.</p><div class="grid"><div><p class="muted">Entreprise</p><h2>{{ $company?->name ?? 'Aucune entreprise associée' }}</h2></div><div><p class="muted">Statut de vérification</p><h2>{{ $company?->status ?? 'À vérifier' }}</h2></div></div><p class="hint">La publication d'offres et la consultation des candidatures seront activées après la mise en place des permissions et de la vérification entreprise.</p></div>
@endsection