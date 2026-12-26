@extends('layouts.app')
@section('title','Examen de l’offre · '.$item->title)
@section('content')
<div class="card">
    <span class="pill">Administration · Examen de l’offre #{{ $item->id }}</span>
    <h1 style="margin-top:14px">{{ $item->title }}</h1>
    <p class="muted">{{ $item->company_name }} · {{ $item->city ?: 'Lieu non précisé' }} · {{ $item->country_code }}</p>
    <div class="grid" style="margin:22px 0;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:22px">
        <div><span class="muted" style="display:block;margin-bottom:8px">Statut actuel</span><h2>{{ ['draft'=>'Brouillon','pending_review'=>'À valider','published'=>'Publiée','paused'=>'Suspendue','closed'=>'Clôturée','rejected'=>'Refusée'][$item->status] ?? $item->status }}</h2></div>
        <div><span class="muted" style="display:block;margin-bottom:8px">Entreprise</span><h2>{{ $item->company_status }}</h2></div>
        <div><span class="muted" style="display:block;margin-bottom:8px">Type de contrat</span><h2>{{ ['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'][$item->contract_type] ?? 'Non précisé' }}</h2></div>
        <div><span class="muted" style="display:block;margin-bottom:8px">Mode de travail</span><h2>{{ ['onsite'=>'Sur site','hybrid'=>'Hybride','remote'=>'Télétravail'][$item->workplace_type] ?? 'Non précisé' }}</h2></div>
        <div><span class="muted" style="display:block;margin-bottom:8px">Recruteur</span><strong>{{ $item->recruiter_name ?: 'Non renseigné' }}</strong><br><span class="muted">{{ $item->recruiter_email ?: '' }}</span></div>
        <div><span class="muted" style="display:block;margin-bottom:8px">Date limite</span><strong>{{ $item->expires_at ? \Illuminate\Support\Carbon::parse($item->expires_at)->format('d/m/Y') : 'Non précisée' }}</strong></div>
    </div>
    <h2>Description complète</h2>
    <div style="white-space:pre-line;line-height:1.75;margin:16px 0 28px">{{ $item->description }}</div>
    <div style="border-top:1px solid #e4e8f0;padding-top:22px">
        <h2>Décision de modération</h2>
        @if($item->status === 'pending_review')
            <p class="muted">Lisez l’annonce complète avant de choisir de la publier ou de la refuser.</p>
            <form method="post" action="{{ route('admin.offers.status',$item->id) }}" onsubmit="return confirm('Confirmer cette décision de modération ?')">
                @csrf @method('PATCH')
                <div class="field"><label>Décision</label><select name="status" required><option value="pending_review" selected>Maintenir en attente</option><option value="published">Approuver et publier</option><option value="rejected">Refuser l’annonce</option></select></div>
                <div class="field"><label>Motif (obligatoire en cas de refus)</label><textarea name="reason" maxlength="1000" rows="4" style="width:100%;padding:12px;border:1px solid #cfd6e2;border-radius:9px;font:inherit"></textarea></div>
                <button class="btn" type="submit">Enregistrer la décision</button>
            </form>
        @else
            <p class="muted">Cette annonce n’est pas actuellement en attente de validation. Les décisions restent disponibles dans la liste de modération.</p>
        @endif
        <a class="btn secondary" href="{{ route('admin.offers.index',['status'=>'pending_review']) }}" style="margin-top:14px">Retour aux offres à valider</a>
    </div>
</div>
@endsection
