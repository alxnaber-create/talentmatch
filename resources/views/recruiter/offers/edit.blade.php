@extends('layouts.app')
@section('title','Modifier une offre')
@section('content')
<div class="card">
    <span class="pill">Espace recruteur · {{ $company->name }}</span>
    <h1 style="margin-top:14px">Modifier l'offre</h1>
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('recruiter.offers.update',$offer->id) }}">
        @csrf @method('PUT')
        <div class="field"><label for="title">Intitulé du poste *</label><input id="title" name="title" required maxlength="180" value="{{ old('title',$offer->title) }}"></div>
        <div class="grid">
            <div class="field"><label>Type de contrat</label><select name="contract_type"><option value="">Sélectionner</option>@foreach(['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'] as $value=>$label)<option value="{{ $value }}" @selected(old('contract_type',$offer->contract_type)===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label>Mode de travail</label><select name="workplace_type"><option value="">Sélectionner</option>@foreach(['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'] as $value=>$label)<option value="{{ $value }}" @selected(old('workplace_type',$offer->workplace_type)===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label>Ville</label><input name="city" value="{{ old('city',$offer->city) }}"></div>
            <div class="field"><label>Pays (code ISO à 2 lettres)</label><input name="country_code" maxlength="2" value="{{ old('country_code',$offer->country_code) }}"></div>
            <div class="field"><label>Date limite</label><input type="date" name="expires_at" min="{{ now()->addDay()->toDateString() }}" value="{{ old('expires_at',$offer->expires_at?->format('Y-m-d')) }}"></div>
        </div>
        <div class="field"><label>Description *</label><textarea name="description" required minlength="40" maxlength="20000" rows="10" style="width:100%;padding:12px;border:1px solid #cfd6e2;border-radius:9px;font:inherit">{{ old('description',$offer->description) }}</textarea></div>
        @include('recruiter.offers._requirements')
        <button class="btn" type="submit">Enregistrer les modifications</button>
        <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">Annuler</a>
    </form>
</div>
@endsection
