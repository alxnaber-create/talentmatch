@extends('layouts.app')
@section('title', __('candidate.assessment_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('candidate.candidate_space') }}</span>
    <h1>{{ __('candidate.assessment_title') }}</h1>
    <p class="muted">{{ __('candidate.assessment_intro', ['language' => strtoupper($assessment->native_language)]) }}</p>
    <form method="POST" action="{{ route('candidate.assessments.audio') }}" enctype="multipart/form-data">
        @csrf
        <h2>{{ __('candidate.english_section') }}</h2>
        @foreach(['english_intro'=>__('candidate.professional_intro'),'english_scenario'=>__('candidate.scenario'),'english_argument'=>__('candidate.argumentation')] as $field=>$label)
            <label>{{ $label }} <input type="file" name="{{ $field }}" accept="audio/*"></label>
            <p class="muted">{{ !empty(($assessment->audio_paths ?? [])[$field]) ? __('candidate.recording_received') : __('candidate.no_recording') }}</p>
        @endforeach
        <h2>{{ __('candidate.native_section', ['language' => strtoupper($assessment->native_language)]) }}</h2>
        @foreach(['native_intro'=>__('candidate.professional_intro'),'native_scenario'=>__('candidate.scenario'),'native_argument'=>__('candidate.argumentation')] as $field=>$label)
            <label>{{ $label }} <input type="file" name="{{ $field }}" accept="audio/*"></label>
            <p class="muted">{{ !empty(($assessment->audio_paths ?? [])[$field]) ? __('candidate.recording_received') : __('candidate.no_recording') }}</p>
        @endforeach
        <button class="btn" type="submit">{{ __('candidate.save_audio') }}</button>
    </form>
    <hr>
    <h2>{{ __('candidate.quiz_title') }}</h2>
    <p class="muted">{{ __('candidate.quiz_duration', ['minutes' => config('language_quiz.duration_minutes', 15)]) }}</p>
    @if($assessment->status === 'completed' && $assessment->quiz_completed_at)
        <p>{{ __('candidate.quiz_result') }} : <strong>{{ $assessment->quiz_score }}%</strong></p>
        <p>{{ __('candidate.english_label') }} : {{ $assessment->english_level ?? __('candidate.not_assessed') }} · {{ __('candidate.native_label') }} : {{ $assessment->native_level ?? __('candidate.not_assessed') }}</p>
        <p class="muted">{{ __('candidate.quiz_disclaimer') }}</p>
    @elseif($assessment->quiz_started_at && $quizQuestions)
        <p><strong>{{ __('candidate.quiz_time_left') }} : <span id="quiz-countdown">15:00</span></strong></p>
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
            <button class="btn" type="submit">{{ __('candidate.finish_quiz') }}</button>
        </form>
    @else
        @if($assessment->status === 'quiz_expired')<p class="muted">{{ __('candidate.quiz_expired') }}</p>@endif
        <form method="POST" action="{{ route('candidate.assessments.quiz.start') }}">
            @csrf
            <button class="btn secondary" type="submit">{{ __('candidate.start_quiz') }}</button>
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
    <p class="muted">{{ __('candidate.audio_formats') }}</p>
</div>
@endsection
