@extends('layouts.app')
@section('title','Vérification des entreprises')
@section('content')
<div class="card">
    <span class="pill">Administration</span>
    <h1 style="margin-top:14px">Vérification des entreprises</h1>
    <p class="muted">Réservé aux adresses explicitement autorisées dans TALENTMATCH_ADMIN_EMAILS.</p>
    @if($companies->isEmpty())
        <p>Aucune entreprise enregistrée.</p>
    @else
        @foreach($companies as $company)
            <div style="border-top:1px solid #e4e8f0;padding:18px 0">
                <div class="grid">
                    <div><strong>{{ $company->name }}</strong><div class="muted">{{ $company->country_code }} · {{ $company->website }}</div></div>
                    <div><strong>Statut : {{ $company->status }}</strong><div class="muted">Créée le {{ $company->created_at->format('d/m/Y') }}</div></div>
                </div>
                <form method="post" action="{{ route('admin.companies.status', $company) }}" class="grid" style="align-items:end">
                    @csrf @method('PATCH')
                    <div class="field"><label>Nouveau statut</label><select name="status"><option value="pending" @selected($company->status === 'pending')>En attente</option><option value="verified" @selected($company->status === 'verified')>Vérifiée</option><option value="rejected" @selected($company->status === 'rejected')>Refusée</option><option value="suspended" @selected($company->status === 'suspended')>Suspendue</option></select></div>
                    <div class="field"><button class="btn" type="submit">Enregistrer</button></div>
                </form>
            </div>
        @endforeach
        {{ $companies->links() }}
    @endif
</div>
@endsection
