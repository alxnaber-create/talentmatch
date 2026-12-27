@extends('layouts.app')
@section('title', __('recruiter.recruiter_space'))
@section('content')
<div class="card">
    <span class="pill">{{ __('recruiter.recruiter_space') }}</span>
    <h1 style="margin-top:14px">{{ __('recruiter.welcome', ['name' => auth()->user()->name]) }}</h1>
    <p class="muted">Gérez les offres et les recrutements de votre entreprise depuis cet espace.</p>
    <div class="grid" style="margin:24px 0">
        <div><p class="muted">{{ __('recruiter.company') }}</p><h2>{{ $company?->name ?? __('recruiter.no_company') }}</h2></div>
        <div><p class="muted">{{ __('recruiter.verification_status') }}</p><h2>{{ $company?->status ?? __('recruiter.to_verify') }}</h2></div>
    </div>
    @if($company && $company->status === 'verified')
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:22px">
            <a class="btn" href="{{ route('recruiter.offers.create') }}">{{ __('recruiter.create_offer') }}</a>
            <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">{{ __('recruiter.manage_offers') }}</a>
            <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">{{ __('recruiter.received_applications') }}</a>
            @php($teamMembership = auth()->user()->companyMemberships()->where('company_id', $company->id)->where('status', 'active')->first())
            @if($teamMembership && in_array($teamMembership->role, ['owner', 'admin'], true))
                <a class="btn secondary" href="{{ route('recruiter.team.index') }}">{{ __('recruiter.manage_team') }}</a>
            @endif
        </div>
        <p class="hint" style="margin-top:18px">{{ __('recruiter.draft_notice') }}</p>
    @else
        <p class="hint">{{ __('recruiter.verification_required') }}</p>
    @endif

    @if($company && $company->status === 'verified')
        <p style="margin-top:18px"><a class="btn secondary" href="{{ route('recruiter.billing.index') }}">{{ __('recruiter.billing') }}</a></p>
        <div style="border-top:1px solid #e4e8f0;margin-top:28px;padding-top:22px">
            <h2>{{ __('recruiter.language_tracking') }}</h2>
            <p class="muted">{{ __('recruiter.scope_notice') }}</p>
            <div class="grid" style="margin:18px 0">
                <div class="card"><p class="muted">{{ __('recruiter.active_applications') }}</p><h2>{{ $assessmentStats['applications'] }}</h2></div>
                <div class="card"><p class="muted">{{ __('recruiter.audio_submitted') }}</p><h2>{{ $assessmentStats['audio_submitted'] }}</h2></div>
                <div class="card"><p class="muted">{{ __('recruiter.quiz_completed') }}</p><h2>{{ $assessmentStats['quiz_completed'] }}</h2></div>
                <div class="card"><p class="muted">{{ __('recruiter.human_reviews') }}</p><h2>{{ $assessmentStats['reviews'] }}</h2></div>
            </div>
            <h3>{{ __('recruiter.recent_applications') }}</h3>
            @forelse($assessmentRows as $row)
                <div style="padding:14px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap">
                    <div>
                        <strong>{{ $row->public_id }}</strong> · {{ $row->offer_title }}
                        <p class="muted" style="margin:4px 0">
                            {{ __('recruiter.audios') }} : {{ $row->audio_submitted_at ? __('recruiter.submitted') : __('recruiter.pending') }} ·
                            {{ __('recruiter.quiz') }} : {{ $row->quiz_completed_at ? ($row->quiz_score . '%') : __('recruiter.pending') }} ·
                            {{ __('recruiter.human_review') }} : {{ $row->review_id ? __('recruiter.completed') : __('recruiter.to_do') }}
                        </p>
                        @if($row->english_level || $row->native_level)
                            <p class="muted" style="margin:4px 0">{{ __('recruiter.indicative_levels') }} : {{ __('recruiter.english') }} {{ $row->english_level ?? '—' }} · {{ __('recruiter.native_language') }} {{ $row->native_level ?? '—' }}</p>
                        @endif
                    </div>
                    <a class="btn btn-secondary" href="{{ route('recruiter.applications.scorecard', $row->application_id) }}">{{ __('recruiter.open_scorecard') }}</a>
                </div>
            @empty
                <p class="muted">{{ __('recruiter.no_applications') }}</p>
            @endforelse
            <a class="btn secondary" href="{{ route('recruiter.applications.index') }}">{{ __('recruiter.all_applications') }}</a>
        </div>
    @endif
</div>
@endsection
