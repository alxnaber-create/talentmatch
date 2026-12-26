@extends('layouts.app')
@section('title','Espace candidat')
@section('content')
<div class="card"><span class="pill">Espace candidat</span><h1 style="margin-top:14px">Bienvenue sur TalentMatch</h1><p class="muted">Votre profil est créé. Complétez-le progressivement avant de postuler.</p><div class="grid"><div><p class="muted">Identifiant candidat</p><h2>{{ $profile?->public_id ?? 'À configurer' }}</h2></div><div><p class="muted">Langue maternelle</p><h2>{{ strtoupper($profile?->native_language ?? '—') }}</h2></div><div><p class="muted">Visibilité du profil</p><h2>{{ $profile?->visibility ?? 'private' }}</h2></div></div><p class="hint">Les offres, candidatures, évaluations et documents seront ajoutés ensuite. Aucun CV n'est demandé ni partagé à ce stade.</p></div>
@endsection