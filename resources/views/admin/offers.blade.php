@extends('layouts.app')
@section('title','Modération des offres')
@section('content')
<div class="card">
    <span class="pill">Administration</span>
    <h1 style="margin-top:14px">Modération des offres</h1>
    <p class="muted">Contrôlez les offres avant et après publication. Une entreprise non vérifiée ne peut pas publier.</p>

    <div class="grid">
        <div class="card"><span class="muted">Total</span><h2>{{ $counts['total'] }}</h2></div>
        <div class="card"><span class="muted">Brouillons</span><h2>{{ $counts['draft'] }}</h2></div>
        <div class="card"><span class="muted">À valider</span><h2>{{ $counts['pending_review'] }}</h2></div>
        <div class="card"><span class="muted">Publiées</span><h2>{{ $counts['published'] }}</h2></div>
        <div class="card"><span class="muted">Suspendues</span><h2>{{ $counts['paused'] }}</h2></div>
        <div class="card"><span class="muted">Refusées</span><h2>{{ $counts['rejected'] }}</h2></div>
    </div>

    <form method="get" class="grid" style="align-items:end;margin:18px 0">
        <div class="field"><label>Recherche</label><input name="q" value="{{ request('q') }}" placeholder="Titre, entreprise ou ville"></div>
        <div class="field"><label>Statut</label><select name="status"><option value="">Tous</option><option value="draft" @selected(request('status')==='draft')>Brouillon</option><option value="pending_review" @selected(request('status')==='pending_review')>À valider</option><option value="published" @selected(request('status')==='published')>Publiée</option><option value="paused" @selected(request('status')==='paused')>Suspendue</option><option value="closed" @selected(request('status')==='closed')>Clôturée</option><option value="rejected" @selected(request('status')==='rejected')>Refusée</option></select></div>
        <div class="field"><label>Créée à partir du</label><input type="date" name="from" value="{{ request('from') }}"></div>
        <div class="field"><label>Créée jusqu'au</label><input type="date" name="to" value="{{ request('to') }}"></div>
        <div class="field"><button class="btn" type="submit">Appliquer les filtres</button> <a class="btn secondary" href="{{ route('admin.offers.index') }}">Réinitialiser</a></div>
    </form>

    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;min-width:850px">
            <thead><tr><th align="left">Offre</th><th align="left">Entreprise</th><th align="left">Lieu</th><th align="left">Statut</th><th align="left">Dates</th><th align="left">Décision</th></tr></thead>
            <tbody>
            @forelse($offers as $item)
                <tr style="border-top:1px solid #e4e8f0">
                    <td style="padding:14px 6px"><strong>{{ $item->title }}</strong><br><span class="muted">#{{ $item->id }}</span><br><a class="btn secondary" style="display:inline-block;margin-top:8px" href="{{ route('admin.offers.show',$item->id) }}">Consulter l’offre</a></td>
                    <td>{{ $item->company_name }}<br><span class="muted">Entreprise : {{ $item->company_status }}</span></td>
                    <td>{{ $item->city ?: '—' }} {{ $item->country_code }}</td>
                    <td><span class="pill">{{ ['draft'=>'Brouillon','pending_review'=>'À valider','published'=>'Publiée','paused'=>'Suspendue','closed'=>'Clôturée','rejected'=>'Refusée'][$item->status] ?? $item->status }}</span></td>
                    <td><span class="muted">Créée : {{ \Illuminate\Support\Carbon::parse($item->created_at)->format('d/m/Y') }}</span><br><span class="muted">Expire : {{ $item->expires_at ? \Illuminate\Support\Carbon::parse($item->expires_at)->format('d/m/Y') : '—' }}</span></td>
                    <td>
                        <form method="post" action="{{ route('admin.offers.status',$item->id) }}" onsubmit="return confirm('Confirmer cette décision ?')">
                            @csrf @method('PATCH')
                            <div class="field"><select name="status"><option value="draft" @selected($item->status==='draft')>Brouillon</option><option value="pending_review" @selected($item->status==='pending_review')>À valider</option><option value="published" @selected($item->status==='published')>Publier</option><option value="paused" @selected($item->status==='paused')>Suspendre</option><option value="closed" @selected($item->status==='closed')>Clôturer</option><option value="rejected" @selected($item->status==='rejected')>Refuser</option></select></div>
                            <div class="field"><input name="reason" maxlength="1000" placeholder="Motif obligatoire si refus"></div>
                            <button class="btn secondary" type="submit">Enregistrer</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" style="padding:20px">Aucune offre ne correspond à ces filtres.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:18px">{{ $offers->links() }}</div>
</div>
@endsection
