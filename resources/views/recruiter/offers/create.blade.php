@extends('layouts.app')
@section('title', __('recruiter.create_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('recruiter.recruiter_space') }} · {{ $company->name }}</span>
    <h1 style="margin-top:14px">{{ __('recruiter.create_title') }}</h1>
    <p class="muted">{{ __('recruiter.draft_intro') }}</p>
    @if($errors->any())<div class="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('recruiter.offers.store') }}">
        @csrf
        <div class="field"><label for="title">{{ __('recruiter.job_title') }} *</label><input id="title" name="title" required maxlength="180" value="{{ old('title') }}" placeholder="Customer Support Specialist"></div>
        <div class="grid">
            <div class="field"><label for="contract_type">{{ __('recruiter.contract_type') }}</label><select id="contract_type" name="contract_type"><option value="">{{ __('recruiter.select') }}</option>@foreach(['permanent'=>'CDI','fixed_term'=>'CDD','temporary'=>'Intérim','internship'=>'Stage','freelance'=>'Freelance'] as $value=>$label)<option value="{{ $value }}" @selected(old('contract_type')===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="workplace_type">{{ __('recruiter.workplace_type') }}</label><select id="workplace_type" name="workplace_type"><option value="">{{ __('recruiter.select') }}</option>@foreach(['onsite'=>'onsite','hybrid'=>'hybrid','remote'=>'remote'] as $value=>$key)<option value="{{ $value }}" @selected(old('workplace_type')===$value)>{{ __('recruiter.'.$key) }}</option>@endforeach</select></div>
            <div class="field"><label for="city">{{ __('recruiter.city') }}</label><input id="city" name="city" value="{{ old('city') }}"></div>
            <div class="field"><label for="country_code">{{ __('recruiter.country_code') }}</label><input id="country_code" name="country_code" maxlength="2" value="{{ old('country_code', $company->country_code) }}" placeholder="BG"></div>
            <div class="field"><label for="expires_at">{{ __('recruiter.deadline') }}</label><input id="expires_at" type="date" name="expires_at" min="{{ now()->addDay()->toDateString() }}" value="{{ old('expires_at') }}"></div>
        </div>
        <div class="field"><label for="description">{{ __('recruiter.description') }} *</label><textarea id="description" name="description" required minlength="40" maxlength="20000" rows="9" style="width:100%;padding:12px;border:1px solid #cfd6e2;border-radius:9px;font:inherit">{{ old('description') }}</textarea><p class="muted">{{ __('recruiter.description_help') }}</p></div>
        @include('recruiter.offers._requirements')
        <button class="btn" type="submit">{{ __('recruiter.save_draft') }}</button>
        <a class="btn secondary" href="{{ route('recruiter.offers.index') }}">{{ __('recruiter.cancel') }}</a>
    </form>
</div>
@endsection
