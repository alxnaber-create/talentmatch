@extends('layouts.app')
@section('title', __('recruiter.applications_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('recruiter.recruiter_space') }} · {{ $company->name }}</span><h1 style="margin-top:14px">{{ __('recruiter.applications_title') }}</h1>
    <p class="muted">{{ __('recruiter.applications_intro') }}</p>
    <form method="GET" action="{{ route('recruiter.applications.index') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;padding:18px 0">
        <div class="field"><label for="q">{{ __('recruiter.candidate_id') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="80" placeholder="{{ __('recruiter.enter_id') }}"></div>
        <div class="field"><label for="status">{{ __('recruiter.status') }}</label><select id="status" name="status"><option value="">{{ __('recruiter.all_statuses') }}</option>@foreach(['submitted'=>'new','under_review'=>'in_review','shortlisted'=>'shortlisted','rejected'=>'refused','hired'=>'hired'] as $value=>$key)<option value="{{ $value }}" @selected(($filters['status'] ?? '')===$value)>{{ __('recruiter.'.$key) }}</option>@endforeach</select></div>
        <div class="field"><label for="offer">{{ __('recruiter.offer') }}</label><select id="offer" name="offer"><option value="">{{ __('recruiter.all_offers') }}</option>@foreach($offers as $offer)<option value="{{ $offer->id }}" @selected((string)($filters['offer'] ?? '')===(string)$offer->id)>{{ $offer->title }}</option>@endforeach</select></div>
        <div class="field"><label for="assessment">{{ __('recruiter.language_assessment') }}</label><select id="assessment" name="assessment"><option value="">{{ __('recruiter.all_states') }}</option>
            @foreach(['audio_pending'=>'audio_pending','audio_submitted'=>'audio_submitted','quiz_pending'=>'quiz_pending','quiz_completed'=>'quiz_completed','review_pending'=>'review_pending','review_completed'=>'review_completed'] as $value=>$key)<option value="{{ $value }}" @selected(($filters['assessment'] ?? '')===$value)>{{ __('recruiter.'.$key) }}</option>@endforeach
        </select></div>
        <div style="display:flex;gap:8px;align-items:end"><button class="btn" type="submit">{{ __('recruiter.filter') }}</button><a class="btn btn-secondary" href="{{ route('recruiter.applications.index') }}">{{ __('recruiter.reset') }}</a></div>
    </form>
    @if(session('status'))<div class="alert">{{ session('status') }}</div>@endif
    <p class="muted">{{ __('recruiter.matching_count', ['count' => $applications->total()]) }}</p>
    @forelse($applications as $application)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
                <div><h2>{{ $application->candidateProfile?->public_id ?? __('recruiter.candidate') }}</h2><p class="muted">{{ $application->jobOffer?->title }} · {{ $application->candidateProfile?->native_language ? strtoupper($application->candidateProfile->native_language) : '' }}</p></div>
                <strong>{{ ['submitted'=>__('recruiter.new'),'under_review'=>__('recruiter.in_review'),'shortlisted'=>__('recruiter.shortlisted'),'rejected'=>__('recruiter.refused'),'hired'=>__('recruiter.hired'),'withdrawn'=>__('recruiter.withdrawn')][$application->status] ?? $application->status }}</strong>
            </div>
            @if($application->candidateProfile)
                @if(! $application->withdrawn_at && $application->status !== 'withdrawn' && $application->cvPublications?->isNotEmpty())
                    <p style="margin-top:10px"><a class="btn btn-secondary" href="{{ route('recruiter.applications.cv', $application->id) }}">{{ __('recruiter.download_anonymized') }}</a></p>
                @endif
                @if(! $application->withdrawn_at && $application->status !== 'withdrawn')
                    <p style="margin-top:10px"><a class="btn btn-secondary" href="{{ route('recruiter.applications.scorecard', $application->id) }}">{{ __('recruiter.view_scorecard') }}</a></p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
                        <form method="post" action="{{ route('recruiter.applications.interest', $application->id) }}">@csrf<button class="btn btn-secondary" type="submit">{{ __('recruiter.interested') }}</button></form>
                        <a class="btn btn-secondary" href="{{ route('recruiter.applications.cv-original', $application->id) }}">{{ __('recruiter.download_original') }}</a>
                    </div>
                @endif
                <form method="post" action="{{ route('recruiter.applications.status',$application->id) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-top:12px">@csrf @method('PATCH')
                    <div class="field"><label>{{ __('recruiter.change_status') }}</label><select name="status" required><option value="under_review">{{ __('recruiter.reviewing') }}</option><option value="shortlisted">{{ __('recruiter.select_candidate') }}</option><option value="rejected">{{ __('recruiter.do_not_select') }}</option><option value="hired">{{ __('recruiter.recruited') }}</option></select></div>
                    <div class="field" style="flex:1;min-width:220px"><label>{{ __('recruiter.internal_note') }}</label><input name="note" maxlength="1000" placeholder="{{ __('recruiter.internal_comment') }}"></div>
                    <button class="btn" type="submit">{{ __('recruiter.save') }}</button>
                </form>
            @else
                <p class="muted" style="margin-top:12px">{{ __('recruiter.withdrawn_notice') }}</p>
            @endif
        </div>
    @empty
        <p class="muted">{{ __('recruiter.no_applications_received') }}</p>
    @endforelse
    <div style="margin-top:18px">{{ $applications->links() }}</div>
</div>
@endsection
