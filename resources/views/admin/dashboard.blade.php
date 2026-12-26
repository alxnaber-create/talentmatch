@extends('layouts.app')
@section('title','Administration')
@section('content')
<div class="card">
    <span class="pill">Administration TalentMatch</span>
    <h1 style="margin-top:14px">Vue d’ensemble</h1>
    <p class="muted">Pilotage de la plateforme et suivi des opérations.</p>
    <p style="margin-top:16px"><a class="btn btn-secondary" href="{{ route('admin.cv-reviews.index') }}">Contrôler les CV en attente →</a></p>
    <div class="grid" style="margin-top:24px">
        @foreach([['Utilisateurs',$stats['users']],['Candidats',$stats['candidates']],['Recruteurs',$stats['recruiters']],['Entreprises à vérifier',$stats['companies_pending']],['Entreprises vérifiées',$stats['companies_verified']],['Offres',$stats['offers']],['Candidatures',$stats['applications']]] as [$label,$value])
            <div style="background:#f7f8fc;border:1px solid #e4e8f0;border-radius:12px;padding:18px"><div class="muted">{{ $label }}</div><div style="font-size:30px;font-weight:800">{{ number_format($value, 0, ',', ' ') }}</div></div>
        @endforeach
    </div>
</div>
<div class="grid" style="margin-top:20px">
    <div class="card"><h2>Derniers utilisateurs</h2>@forelse($recentUsers as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->name }}</strong><br><span class="muted">{{ $item->email }} · {{ $item->account_type }} · {{ $item->status }}</span></p>@empty<p class="muted">Aucun utilisateur.</p>@endforelse<a href="{{ route('admin.users.index') }}">Gérer les utilisateurs →</a></div>
    <div class="card"><h2>Entreprises récentes</h2>@forelse($recentCompanies as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->name }}</strong><br><span class="muted">{{ $item->country_code }} · {{ $item->status }}</span></p>@empty<p class="muted">Aucune entreprise.</p>@endforelse<a href="{{ route('admin.companies.index') }}">Vérifier les entreprises →</a></div>
</div>
<div class="card" style="margin-top:20px"><h2>Dernières actions d’administration</h2>@forelse($recentAudit as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->action }}</strong> · {{ $item->created_at }}</p>@empty<p class="muted">Aucune action enregistrée pour le moment.</p>@endforelse<a href="{{ route('admin.audit.index') }}">Consulter le journal complet →</a></div>
@endsection
