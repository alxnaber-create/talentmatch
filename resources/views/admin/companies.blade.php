@extends('layouts.app')
@section('title','Gestion des entreprises')
@section('content')
<div class="card">
    <span class="pill">Administration</span>
    <h1 style="margin-top:14px">Gestion des entreprises</h1>
    <p class="muted">Vérifiez les entreprises avant de leur permettre de publier des offres. Chaque décision est inscrite dans le journal d’audit.</p>
    <div class="grid">
        <div class="card"><span class="muted">Total</span><h2>{{ $counts['total'] }}</h2></div>
        <div class="card"><span class="muted">En attente</span><h2>{{ $counts['pending'] }}</h2></div>
        <div class="card"><span class="muted">Vérifiées</span><h2>{{ $counts['verified'] }}</h2></div>
        <div class="card"><span class="muted">Refusées / suspendues</span><h2>{{ $counts['rejected'] + $counts['suspended'] }}</h2></div>
    </div>
    <form method="get" class="grid" style="align-items:end;margin-top:18px">
        <div class="field"><label>Recherche</label><input name="q" value="{{ request('q') }}" placeholder="Entreprise, site, pays ou numéro d'enregistrement"></div>
        <div class="field"><label>Statut</label><select name="status"><option value="">Tous</option><option value="pending" @selected(request('status')==='pending')>En attente</option><option value="verified" @selected(request('status')==='verified')>Vérifiée</option><option value="rejected" @selected(request('status')==='rejected')>Refusée</option><option value="suspended" @selected(request('status')==='suspended')>Suspendue</option></select></div>
        <div class="field"><button class="btn" type="submit">Appliquer les filtres</button> <a class="btn secondary" href="{{ route('admin.companies.index') }}">Réinitialiser</a></div>
    </form>
    @forelse($companies as $company)
        <section style="border-top:1px solid #e4e8f0;padding:20px 0">
            <div class="grid">
                <div><h2>{{ $company->name }}</h2><div class="muted">{{ $company->country_code ?: 'Pays non renseigné' }} · {{ $company->website ?: 'Site non renseigné' }}</div><div class="muted">N° d’enregistrement : {{ $company->registration_number ?: 'Non renseigné' }}</div></div>
                <div><strong>Statut : {{ ['pending'=>'En attente','verified'=>'Vérifiée','rejected'=>'Refusée','suspended'=>'Suspendue'][$company->status] ?? $company->status }}</strong><div class="muted">Créée le {{ $company->created_at->format('d/m/Y') }}</div><div class="muted">{{ $company->members_count }} membre(s) · {{ $company->offers_count }} offre(s)</div></div>
            </div>
            <div style="margin:14px 0"><strong>Contacts de l’entreprise</strong>
                @forelse($company->members as $member)
                    <div class="muted">{{ $member->user?->name ?? 'Compte supprimé' }} · {{ $member->user?->email ?? '—' }} · {{ $member->role }} · {{ $member->status }}</div>
                @empty <div class="muted">Aucun membre.</div> @endforelse
            </div>
            <form method="post" action="{{ route('admin.companies.status', $company) }}" class="grid" style="align-items:end" onsubmit="return confirm('Confirmer cette décision concernant l’entreprise ?')">
                @csrf @method('PATCH')
                <div class="field"><label>Nouveau statut</label><select name="status"><option value="pending" @selected($company->status==='pending')>En attente</option><option value="verified" @selected($company->status==='verified')>Vérifiée</option><option value="rejected" @selected($company->status==='rejected')>Refusée</option><option value="suspended" @selected($company->status==='suspended')>Suspendue</option></select></div>
                <div class="field"><label>Motif (obligatoire pour refus / suspension)</label><input name="reason" maxlength="1000" placeholder="Motif de la décision"></div>
                <div class="field"><button class="btn" type="submit">Enregistrer la décision</button></div>
            </form>
        </section>
    @empty
        <p style="padding:20px 0">Aucune entreprise ne correspond à ces filtres.</p>
    @endforelse
    <div style="margin-top:18px">{{ $companies->links() }}</div>
</div>
@endsection
