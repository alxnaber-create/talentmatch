@extends('layouts.app')
@section('title', __('ui.recruiter_signup'))
@section('content')
<div class="card narrow">
    <span class="pill">{{ __('ui.recruiter') }}</span>
    <h1 style="margin-top:14px">{{ __('ui.create_company') }}</h1>
    <p class="muted">{{ __('ui.company_pending') }}</p>
    @if($errors->any())<div class="alert" role="alert" style="background:#fef3f2;color:#b42318">{{ __('ui.validation_error') }}</div>@endif
    <form method="post" action="{{ route('register.recruiter.store') }}">@csrf
        <div class="field"><label for="contact_name">{{ __('ui.contact_name') }}</label><input id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required autocomplete="name">@error('contact_name')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="company_name">{{ __('ui.company_name') }}</label><input id="company_name" name="company_name" value="{{ old('company_name') }}" required>@error('company_name')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="email">{{ __('ui.business_email') }}</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email">@error('email')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="grid">
            <div class="field"><label for="website">{{ __('ui.website') }}</label><input id="website" type="url" name="website" value="{{ old('website') }}" placeholder="https://..."></div>
            <div class="field"><label for="country_code">{{ __('ui.country') }}</label><input id="country_code" name="country_code" value="{{ old('country_code','FR') }}" minlength="2" maxlength="2" required></div>
        </div>
        <div class="field"><label for="preferred_locale">{{ __('ui.interface_language') }}</label><select id="preferred_locale" name="preferred_locale"><option value="fr" @selected(old('preferred_locale', app()->getLocale())==='fr')>Français</option><option value="en" @selected(old('preferred_locale', app()->getLocale())==='en')>English</option><option value="de" @selected(old('preferred_locale', app()->getLocale())==='de')>Deutsch</option><option value="es" @selected(old('preferred_locale', app()->getLocale())==='es')>Español</option></select></div>
        <div class="field"><label for="password">{{ __('ui.password') }}</label><input id="password" type="password" name="password" required autocomplete="new-password"><div class="hint">{{ __('ui.password_hint') }}</div>@error('password')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="password_confirmation">{{ __('ui.confirm_password') }}</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <button class="btn full" type="submit">{{ __('ui.create_recruiter') }}</button>
    </form>
</div>
@endsection
