@extends('layouts.app')
@section('title','Gestion des utilisateurs')
@section('content')
<div class="card">
    <span class="pill">Administration</span>
    <h1 style="margin-top:14px">Gestion des utilisateurs</h1>
    <p class="muted">Consultez les comptes, vérifiez leur statut et gérez les suspensions. Les comptes administrateurs sont protégés.</p>
    <div class="grid">
        <div class="card"><span class="muted">Total</span><h2>{{ $counts['total'] }}</h2></div>
        <div class="card"><span class="muted">Actifs</span><h2>{{ $counts['active'] }}</h2></div>
        <div class="card"><span class="muted">Suspendus</span><h2>{{ $counts['suspended'] }}</h2></div>
        <div class="card"><span class="muted">E-mails non vérifiés</span><h2>{{ $counts['unverified'] }}</h2></div>
    </div>
    <form method="get" class="grid" style="align-items:end;margin-top:18px">
        <div class="field"><label>Recherche</label><input name="q" value="{{ request('q') }}" placeholder="Nom ou adresse e-mail"></div>
        <div class="field"><label>Type de compte</label><select name="type"><option value="">Tous</option><option value="candidate" @selected(request('type')==='candidate')>Candidat</option><option value="recruiter" @selected(request('type')==='recruiter')>Recruteur</option><option value="admin" @selected(request('type')==='admin')>Administrateur</option></select></div>
        <div class="field"><label>Statut</label><select name="status"><option value="">Tous</option><option value="active" @selected(request('status')==='active')>Actif</option><option value="suspended" @selected(request('status')==='suspended')>Suspendu</option></select></div>
        <div class="field"><label>Vérification e-mail</label><select name="verification"><option value="">Tous</option><option value="verified" @selected(request('verification')==='verified')>Vérifié</option><option value="unverified" @selected(request('verification')==='unverified')>Non vérifié</option></select></div>
        <div class="field"><button class="btn" type="submit">Appliquer les filtres</button> <a class="btn secondary" href="{{ route('admin.users.index') }}">Réinitialiser</a></div>
    </form>
    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;min-width:760px">
            <thead><tr><th align="left">Compte</th><th align="left">Type</th><th align="left">E-mail</th><th align="left">Création</th><th align="left">Statut</th><th align="left">Action</th></tr></thead>
            <tbody>
            @forelse($users as $item)
                <tr style="border-top:1px solid #e4e8f0">
                    <td style="padding:14px 6px"><strong>{{ $item->name }}</strong><br><span class="muted">ID #{{ $item->id }}</span></td>
                    <td>{{ ['candidate'=>'Candidat','recruiter'=>'Recruteur','admin'=>'Administrateur'][$item->account_type] ?? $item->account_type }}</td>
                    <td>{{ $item->email }}<br><span class="muted">{{ $item->email_verified_at ? 'E-mail vérifié' : 'E-mail non vérifié' }}</span></td>
                    <td>{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d/m/Y') }}</td>
                    <td><span class="pill">{{ $item->status === 'active' ? 'Actif' : 'Suspendu' }}</span></td>
                    <td>
                        @if($item->account_type !== 'admin' && (int)$item->id !== (int)auth()->id())
                            <form method="post" action="{{ route('admin.users.status',$item->id) }}" onsubmit="return confirm('Confirmer le changement de statut de ce compte ?')">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $item->status==='active'?'suspended':'active' }}">
                                <input type="hidden" name="reason" value="Action depuis le back-office administrateur">
                                <button class="btn {{ $item->status==='active'?'secondary':'' }}" type="submit">{{ $item->status==='active'?'Suspendre':'Réactiver' }}</button>
                            </form>
                        @else <span class="muted">Protégé</span> @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" style="padding:20px">Aucun utilisateur ne correspond à ces filtres.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:18px">{{ $users->links() }}</div>
</div>
@endsection
