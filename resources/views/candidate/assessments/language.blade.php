@extends('layouts.app')
@section('title','Évaluation linguistique')
@section('content')
<div class="card">
    <span class="pill">Espace candidat</span>
    <h1>Évaluation linguistique</h1>
    <p class="muted">Transmettez six courts enregistrements : trois en anglais et trois dans votre langue maternelle ({{ strtoupper($assessment->native_language) }}). Les fichiers restent privés et ne sont accessibles qu’aux recruteurs autorisés à consulter votre candidature.</p>
    <form method="POST" action="{{ route('candidate.assessments.audio') }}" enctype="multipart/form-data">
        @csrf
        <h2>En anglais</h2>
        @foreach(['english_intro'=>'Présentation professionnelle','english_scenario'=>'Mise en situation','english_argument'=>'Argumentation'] as $field=>$label)
            <label>{{ $label }} <input type="file" name="{{ $field }}" accept="audio/*"></label>
            <p class="muted">{{ !empty(($assessment->audio_paths ?? [])[$field]) ? 'Enregistrement reçu' : 'Aucun fichier transmis' }}</p>
        @endforeach
        <h2>Dans votre langue maternelle ({{ strtoupper($assessment->native_language) }})</h2>
        @foreach(['native_intro'=>'Présentation professionnelle','native_scenario'=>'Mise en situation','native_argument'=>'Argumentation'] as $field=>$label)
            <label>{{ $label }} <input type="file" name="{{ $field }}" accept="audio/*"></label>
            <p class="muted">{{ !empty(($assessment->audio_paths ?? [])[$field]) ? 'Enregistrement reçu' : 'Aucun fichier transmis' }}</p>
        @endforeach
        <button class="btn" type="submit">Enregistrer les audios</button>
    </form>
    <p class="muted">Formats acceptés : MP3, WAV, M4A, WebM ou OGG. 20 Mo maximum par fichier. Les niveaux linguistiques ne sont pas encore évalués et ne constituent pas une certification officielle.</p>
</div>
@endsection
