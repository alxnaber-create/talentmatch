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
    <hr>
    <h2>Quiz de compréhension chronométré</h2>
    <p class="muted">Durée : {{ config('language_quiz.duration_minutes', 15) }} minutes. Le quiz comporte des questions en anglais et dans votre langue maternelle.</p>
    @if($assessment->status === 'completed' && $assessment->quiz_completed_at)
        <p>Résultat global : <strong>{{ $assessment->quiz_score }}%</strong></p>
        <p>Anglais : {{ $assessment->english_level ?? 'Non évalué' }} · Langue maternelle : {{ $assessment->native_level ?? 'Non évalué' }}</p>
        <p class="muted">Estimation indicative sur un petit questionnaire de compréhension. Ce résultat n’est pas une certification CECRL et ne doit pas être utilisé seul pour décider d’un recrutement.</p>
    @elseif($assessment->quiz_started_at && $quizQuestions)
        <p><strong>Temps restant : <span id="quiz-countdown">15:00</span></strong></p>
        <form id="language-quiz-form" method="POST" action="{{ route('candidate.assessments.quiz.submit') }}">
            @csrf
            @foreach($quizQuestions as $question)
                <fieldset style="border-top:1px solid #e4e8f0;padding:14px 0">
                    <legend><strong>{{ $question['text'] }}</strong></legend>
                    @foreach($question['options'] as $key=>$option)
                        <label style="display:block;margin:8px 0"><input type="radio" name="answers[{{ $question['id'] }}]" value="{{ $key }}"> {{ $option }}</label>
                    @endforeach
                </fieldset>
            @endforeach
            <button class="btn" type="submit">Terminer le quiz</button>
        </form>
    @else
        @if($assessment->status === 'quiz_expired')<p class="muted">Le temps imparti est écoulé. Vous pouvez recommencer.</p>@endif
        <form method="POST" action="{{ route('candidate.assessments.quiz.start') }}">
            @csrf
            <button class="btn secondary" type="submit">Commencer le quiz</button>
        </form>
    @endif
    @if($assessment->quiz_started_at && !$assessment->quiz_completed_at && $quizQuestions)
        <script>
            (() => {
                const startedAt = new Date(@json($assessment->quiz_started_at->toIso8601String())).getTime();
                const deadline = startedAt + ({{ (int) config('language_quiz.duration_minutes', 15) }} * 60 * 1000);
                const display = document.getElementById('quiz-countdown');
                const form = document.getElementById('language-quiz-form');
                const tick = () => {
                    const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                    if (display) display.textContent = String(Math.floor(remaining / 60)).padStart(2, '0') + ':' + String(remaining % 60).padStart(2, '0');
                    if (remaining <= 0 && form) form.submit();
                };
                tick();
                setInterval(tick, 1000);
            })();
        </script>
    @endif
    <p class="muted">Formats acceptés : MP3, WAV, M4A, WebM ou OGG. 20 Mo maximum par fichier. Les niveaux linguistiques ne sont pas encore évalués et ne constituent pas une certification officielle.</p>
</div>
@endsection
