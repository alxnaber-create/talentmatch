@extends('layouts.app')
@section('title','Examen du CV')
@section('content')
<div class="card">
    <span class="pill">Administration · Contrôle documentaire</span>
    <h1 style="margin-top:14px">CV {{ $item->candidateProfile?->public_id ?? '—' }}</h1>
    <p class="muted">Statut actuel : <strong>{{ $item->processing_status }}</strong></p>
    @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert-error">{{ $errors->first() }}</div>@endif

    @if($item->processing_error)
        <div class="alert alert-error">Erreur de traitement : {{ $item->processing_error }}</div>
    @endif
    @if($item->processing_metadata)
        <h2>Résultats des contrôles automatiques</h2>
        <p>Analyse : <strong>{{ $item->processing_metadata['risk_status'] ?? 'non disponible' }}</strong></p>
        @if(!empty($item->processing_metadata['risk_flags']))
            <ul>@foreach($item->processing_metadata['risk_flags'] as $flag)<li>{{ $flag }}</li>@endforeach</ul>
        @else
            <p class="muted">Aucun identifiant direct détecté par les contrôles limités. Cela ne constitue pas une preuve d’anonymisation.</p>
        @endif
        @if(!empty($item->processing_metadata['generator_warning']))
            <div class="alert alert-warning">{{ $item->processing_metadata['generator_warning'] }}</div>
        @endif
    @endif

    <h2>Préparation du brouillon</h2>
    @if(!$item->anonymized_path)
        <p>Pour les DOCX compatibles, lancez l’extraction locale et la création d’un brouillon privé. Les PDF restent en revue tant que leur parseur local n’est pas configuré.</p>
        <form method="POST" action="{{ route('admin.cv-reviews.prepare', $item->id) }}">
            @csrf
            <button class="btn btn-primary" type="submit">Extraire et générer un brouillon privé</button>
        </form>
    @endif

    <h2 style="margin-top:20px">Brouillon anonymisé</h2>
    @if($item->anonymized_disk && $item->anonymized_path)
        <p>Un brouillon privé est disponible. Téléchargez-le et vérifiez le document complet, y compris les éléments visuels, avant toute décision.</p>
        <a class="btn btn-secondary" href="{{ route('admin.cv-reviews.draft', $item->id) }}">Télécharger le brouillon privé</a>
    @else
        <p class="muted">Aucun brouillon n’a encore été généré. L’approbation est donc impossible.</p>
    @endif

    <div class="alert alert-warning" style="margin-top:18px">
        L’approbation ci-dessous enregistre uniquement une décision de contrôle. Elle ne rend pas le CV accessible aux recruteurs. Vérifiez manuellement les noms, coordonnées, liens, en-têtes, pieds de page, tableaux, images, métadonnées et références indirectement identifiantes.
    </div>

    <h2>Décision administrative</h2>
    <form method="POST" action="{{ route('admin.cv-reviews.decide', $item->id) }}">
        @csrf
        <label for="decision">Décision</label>
        <select id="decision" name="decision" required>
            <option value="blocked">Bloquer le document</option>
            <option value="approved">Approuver le brouillon après contrôle humain</option>
        </select>
        <label for="reason" style="display:block;margin-top:12px">Motif détaillé (obligatoire)</label>
        <textarea id="reason" name="reason" rows="4" minlength="10" maxlength="1000" required placeholder="Décrire les contrôles réalisés et le motif de la décision"></textarea>
        <button class="btn btn-primary" type="submit" style="margin-top:12px">Enregistrer la décision</button>
    </form>

    @if($item->processing_status === 'approved' && $applications->isNotEmpty())
        <h2 style="margin-top:24px">Publication ciblée auprès d'un recruteur</h2>
        <p class="muted">La publication est limitée à une candidature et à l'entreprise qui a publié l'offre. L'approbation seule ne donne aucun accès recruteur.</p>
        <form method="POST" action="{{ route('admin.cv-reviews.publish', $item->id) }}">
            @csrf
            <label for="application_id">Candidature destinataire</label>
            <select id="application_id" name="application_id" required>
                <option value="">Choisir une candidature</option>
                @foreach($applications as $application)
                    <option value="{{ $application->id }}">{{ $application->jobOffer?->title }} · entreprise #{{ $application->jobOffer?->company_id }} · candidature #{{ $application->id }}</option>
                @endforeach
            </select>
            <label for="publication_reason" style="display:block;margin-top:12px">Motif de publication</label>
            <textarea id="publication_reason" name="reason" rows="3" minlength="10" maxlength="500" required placeholder="Justifier la publication de ce CV pour cette candidature"></textarea>
            <button class="btn btn-primary" type="submit" style="margin-top:12px">Publier pour cette seule candidature</button>
        </form>
    @endif
    <p style="margin-top:18px"><a href="{{ route('admin.cv-reviews.index') }}">← Retour à la liste</a></p>
</div>
@endsection
