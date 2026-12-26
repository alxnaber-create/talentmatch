@extends('layouts.app')
@section('title','Mon CV')
@section('content')
<div class="card">
    <span class="pill">Espace candidat · {{ $profile->public_id }}</span>
    <h1 style="margin-top:14px">Mon CV</h1>
    <p class="muted">Formats acceptés : PDF et DOCX. Taille maximale : 5 Mo. Votre fichier original est conservé dans un espace privé et n’est pas accessible aux recruteurs à ce stade.</p>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318;padding:12px;border-radius:8px;margin:12px 0">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('candidate.documents.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="field"><label for="cv">Choisir un CV (PDF ou DOCX)</label><input id="cv" name="cv" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></div>
        <button class="btn" type="submit">Déposer mon CV</button>
    </form>
    <h2 style="margin-top:28px">Mes documents déposés</h2>
    @forelse($documents as $document)
        <div style="padding:15px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
            <div><strong>{{ $document->original_filename ?: 'CV' }}</strong><p class="muted">{{ number_format($document->size_bytes / 1024, 0) }} Ko · Déposé le {{ $document->created_at->format('d/m/Y') }} · Contrôle requis</p></div>
            <div style="display:flex;gap:8px;align-items:center">
                <a class="btn secondary" href="{{ route('candidate.documents.download',$document->id) }}">Télécharger</a>
                <form method="post" action="{{ route('candidate.documents.destroy',$document->id) }}" onsubmit="return confirm('Supprimer ce CV ?')">@csrf @method('DELETE')<button class="btn secondary" type="submit">Supprimer</button></form>
            </div>
        </div>
    @empty
        <p class="muted">Aucun CV déposé.</p>
    @endforelse
</div>
@endsection
