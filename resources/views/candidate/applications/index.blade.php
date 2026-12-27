@extends('layouts.app')
@section('title', __('candidate.applications_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('candidate.candidate_space') }}</span><h1 style="margin-top:14px">{{ __('candidate.applications_title') }}</h1>
    <p class="muted">{{ __('candidate.applications_intro') }}</p>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @forelse($applications as $application)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <h2>{{ $application->jobOffer?->title ?? __('candidate.offer_unavailable') }}</h2>
            <p class="muted">{{ $application->jobOffer?->company?->name }} · {{ $application->jobOffer?->city }}</p>
            <p><strong>{{ ['submitted'=>__('candidate.status_submitted'),'under_review'=>__('candidate.status_under_review'),'shortlisted'=>__('candidate.status_shortlisted'),'rejected'=>__('candidate.status_rejected'),'hired'=>__('candidate.status_hired'),'withdrawn'=>__('candidate.status_withdrawn')][$application->status] ?? $application->status }}</strong></p>
            <p class="muted">{{ __('candidate.submitted_on') }} {{ $application->submitted_at?->format('d/m/Y H:i') ?? '—' }}</p>
            @if(in_array($application->status,['submitted','under_review'],true))
                <form method="post" action="{{ route('candidate.applications.withdraw',$application->id) }}" onsubmit="return confirm('{{ __('candidate.withdraw_confirm') }}')">@csrf<button class="btn secondary" type="submit">{{ __('candidate.withdraw_application') }}</button></form>
            @endif
        </div>
    @empty
        <p class="muted">{{ __('candidate.no_applications') }}</p>
        <a class="btn" href="{{ route('candidate.offers.index') }}">{{ __('candidate.browse_offers') }}</a>
    @endforelse
    <div style="margin-top:18px">{{ $applications->links() }}</div>
</div>
@endsection
