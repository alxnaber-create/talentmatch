@extends('layouts.app')
@section('title',__('candidate.candidate_space'))
@section('content')
<div class="card"><span class="pill">{{ __('candidate.candidate_space') }}</span><h1 style="margin-top:14px">{{ __('candidate.welcome_candidate') }}</h1><p class="muted">{{ __('candidate.profile_created') }}</p><div class="grid"><div><p class="muted">{{ __('candidate.candidate_id') }}</p><h2>{{ $profile?->public_id ?? __('candidate.not_configured') }}</h2></div><div><p class="muted">{{ __('candidate.native_language') }}</p><h2>{{ strtoupper($profile?->native_language ?? '—') }}</h2></div><div><p class="muted">{{ __('candidate.profile_visibility') }}</p><h2>{{ $profile?->visibility ?? __('candidate.private') }}</h2></div></div><p class="hint">{{ __('candidate.cv_private') }}</p><div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px"><a class="btn" href="{{ route('candidate.offers.index') }}">{{ __('candidate.browse_jobs') }}</a><a class="btn secondary" href="{{ route('candidate.applications.index') }}">{{ __('candidate.my_applications') }}</a><a class="btn secondary" href="{{ route('candidate.profile.edit') }}">{{ __('candidate.complete_profile') }}</a><a class="btn secondary" href="{{ route('candidate.documents.index') }}">{{ __('candidate.manage_cv') }}</a><a class="btn secondary" href="{{ route('candidate.assessments.language') }}">{{ __('candidate.language_assessment') }}</a></div><section style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border, #e5e7eb)">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div>
            <h2 style="margin:0">{{ __('candidate.notifications') }}</h2>
            <p class="muted" style="margin:6px 0 0">{{ $unreadNotificationCount }} {{ __('candidate.unread_notifications') }}</p>
        </div>
        <a class="btn secondary" href="{{ route('candidate.notifications.index') }}">{{ __('candidate.all_notifications') }}</a>
    </div>
    @forelse($notifications as $notification)
        <div style="padding:12px 0;border-bottom:1px solid var(--border, #e5e7eb)">
            <strong>{{ $notification->title }}</strong>
            @if(!$notification->read_at)<span class="pill" style="margin-left:8px">{{ __('candidate.new') }}</span>@endif
            <p style="margin:6px 0">{{ $notification->body }}</p>
            <p class="muted" style="margin:0;font-size:13px">{{ $notification->created_at?->format('d/m/Y à H:i') }}</p>
        </div>
    @empty
        <p class="muted" style="margin-top:12px">{{ __('candidate.no_notifications') }}</p>
    @endforelse
</section>
<section style="margin-top:22px;padding-top:18px;border-top:1px solid var(--border, #e5e7eb)">
    <h2>{{ __('candidate.cv_privacy') }}</h2>
    @if($hasCurrentCvSharingConsent)
        <p class="muted">Votre autorisation facultative est active (politique v{{ \App\Models\PrivacyConsent::CV_SHARING_POLICY_VERSION }}). Elle permet uniquement à l’entreprise concernée par une candidature d’accéder à votre CV original pendant 7 jours après avoir cliqué sur « Ce profil m’intéresse ».</p>
        <form method="post" action="{{ route('candidate.privacy.withdraw-cv-sharing') }}">@csrf<button class="btn secondary" type="submit">{{ __('candidate.withdraw_consent') }}</button></form>
    @else
        <p class="muted">{{ __('candidate.no_consent') }}</p>
        <form method="post" action="{{ route('candidate.privacy.grant-cv-sharing') }}">@csrf
            <div class="field check"><input type="checkbox" name="cv_sharing_consent" value="1" id="cvsharing-update" required><label for="cvsharing-update"><strong>J’autorise facultativement le partage de mon CV original (politique v{{ \App\Models\PrivacyConsent::CV_SHARING_POLICY_VERSION }})</strong><br><span class="muted">{{ \App\Models\PrivacyConsent::CV_SHARING_POLICY_TEXT }}</span></label></div>
            <button class="btn secondary" type="submit">{{ __('candidate.save_consent') }}</button>
        </form>
    @endif
    <p class="hint">{{ __('candidate.withdraw_note') }}</p>
</section>
</div>
@endsection
