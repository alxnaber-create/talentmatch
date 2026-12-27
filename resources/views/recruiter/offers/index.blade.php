@extends('layouts.app')
@section('title', __('recruiter.offers_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('recruiter.recruiter_space') }} · {{ $company->name }}</span>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin:14px 0">
        <div><h1>{{ __('recruiter.offers_title') }}</h1><p class="muted">{{ __('recruiter.offers_intro') }}</p></div>
        <a class="btn" href="{{ route('recruiter.offers.create') }}">{{ __('recruiter.create_offer_button') }}</a>
    </div>
    @if(session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @forelse($offers as $offer)
        <div style="padding:18px 0;border-top:1px solid #e4e8f0">
            <div style="display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
                <div><h2>{{ $offer->title }}</h2><p class="muted">{{ $offer->city ?: __('recruiter.location_unspecified') }} · {{ (['permanent'=>__('recruiter.permanent'),'fixed_term'=>__('recruiter.fixed_term'),'temporary'=>__('recruiter.temporary'),'internship'=>__('recruiter.internship'),'freelance'=>__('recruiter.freelance')][$offer->contract_type] ?? __('recruiter.contract_unspecified')) }}</p></div>
                <span class="pill">{{ ['draft'=>__('recruiter.draft'),'pending_review'=>__('recruiter.pending_review'),'published'=>__('recruiter.published'),'paused'=>__('recruiter.paused'),'closed'=>__('recruiter.closed'),'rejected'=>__('recruiter.refused')][$offer->status] ?? $offer->status }}</span>
            </div>
            <p class="muted">{{ __('recruiter.created_on') }} {{ $offer->created_at->format('d/m/Y') }} · {{ __('recruiter.expires_on') }} {{ $offer->expires_at?->format('d/m/Y') ?? __('recruiter.not_defined') }}</p>
            @if($offer->status === 'rejected')<p>{{ __('recruiter.rejected_notice') }}</p>@endif
            @if(in_array($offer->status,['draft','rejected'],true))
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
                    <a class="btn secondary" href="{{ route('recruiter.offers.preview',$offer->id) }}">{{ __('recruiter.preview') }}</a>
                    <a class="btn secondary" href="{{ route('recruiter.offers.edit',$offer->id) }}">{{ __('recruiter.edit') }}</a>
                    <form method="post" action="{{ route('recruiter.offers.submit',$offer->id) }}" onsubmit="return confirm(@js(__('recruiter.confirm_submit')))">@csrf<button class="btn" type="submit">{{ __('recruiter.submit_review') }}</button></form>
                </div>
            @elseif($offer->status === 'pending_review')
                <p class="muted">{{ __('recruiter.under_review_notice') }}</p>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
                    <a class="btn secondary" href="{{ route('recruiter.offers.preview',$offer->id) }}">{{ __('recruiter.preview') }}</a>
                    <form method="post" action="{{ route('recruiter.offers.cancel-review',$offer->id) }}" onsubmit="return confirm(@js(__('recruiter.confirm_cancel_review')))">@csrf<button class="btn secondary" type="submit">{{ __('recruiter.cancel_review') }}</button></form>
                </div>
            @elseif($offer->status === 'published')
                <p>{{ __('recruiter.published_notice') }}</p>
            @endif
        </div>
    @empty
        <p class="muted">{{ __('recruiter.no_offers') }}</p>
    @endforelse
    <div style="margin-top:18px">{{ $offers->links() }}</div>
</div>
@endsection
