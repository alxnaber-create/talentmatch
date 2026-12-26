@extends('layouts.app')
@section('title','Contrôle des CV')
@section('content')
<div class="card">
    <span class="pill">Administration</span>
    <h1 style="margin-top:14px">Contrôle des CV</h1>
    <p class="muted">Les documents originaux ne sont pas affichés ici. Cette liste concerne uniquement le contrôle administratif des brouillons et des dossiers en attente.</p>
    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse">
            <thead><tr><th align="left">Identifiant candidat</th><th align="left">Langue</th><th align="left">Statut</th><th align="left">Date</th><th></th></tr></thead>
            <tbody>
            @forelse($documents as $document)
                <tr style="border-top:1px solid #e4e8f0">
                    <td style="padding:12px 6px">{{ $document->candidateProfile?->public_id ?? 'Profil indisponible' }}</td>
                    <td>{{ strtoupper($document->candidateProfile?->native_language ?? '—') }}</td>
                    <td>{{ $document->processing_status }}</td>
                    <td>{{ $document->created_at }}</td>
                    <td><a class="btn btn-secondary" href="{{ route('admin.cv-reviews.show', $document->id) }}">Examiner</a></td>
                </tr>
            @empty
                <tr><td colspan="5" style="padding:16px">Aucun CV à examiner.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $documents->links() }}
</div>
@endsection
