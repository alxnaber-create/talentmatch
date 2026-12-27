@extends('layouts.app')
@section('title', __('ui.candidate_signup'))
@section('content')
<div class="card narrow">
    <span class="pill">{{ __('ui.candidate') }}</span>
    <h1 style="margin-top:14px">{{ __('ui.create_profile') }}</h1>
    <p class="muted">{{ __('ui.identity_note') }}</p>
    @if($errors->any())<div class="alert" role="alert" style="background:#fef3f2;color:#b42318">{{ __('ui.validation_error') }}</div>@endif
    <form method="post" action="{{ route('register.candidate.store') }}">@csrf
        <div class="grid">
            <div class="field"><label for="first_name">{{ __('ui.first_name') }}</label><input id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name">@error('first_name')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="last_name">{{ __('ui.last_name') }}</label><input id="last_name" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name">@error('last_name')<div class="error">{{ $message }}</div>@enderror</div>
        </div>
        <div class="field"><label for="email">{{ __('ui.email') }}</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email">@error('email')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="grid">
            <div class="field"><label for="native_language">{{ __('ui.native_language') }}</label><select id="native_language" name="native_language" required><option value="">{{ __('ui.choose') }}</option><option value="fr" @selected(old('native_language')==='fr')>Français</option><option value="de" @selected(old('native_language')==='de')>Deutsch</option><option value="es" @selected(old('native_language')==='es')>Español</option></select><div class="hint">FR / GE / ES</div>@error('native_language')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="preferred_locale">{{ __('ui.interface_language') }}</label><select id="preferred_locale" name="preferred_locale"><option value="fr" @selected(old('preferred_locale', app()->getLocale())==='fr')>Français</option><option value="en" @selected(old('preferred_locale', app()->getLocale())==='en')>English</option><option value="de" @selected(old('preferred_locale', app()->getLocale())==='de')>Deutsch</option><option value="es" @selected(old('preferred_locale', app()->getLocale())==='es')>Español</option></select></div>
        </div>
        <div class="field"><label for="password">{{ __('ui.password') }}</label><input id="password" type="password" name="password" required autocomplete="new-password"><div class="hint">{{ __('ui.password_hint') }}</div>@error('password')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="password_confirmation">{{ __('ui.confirm_password') }}</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"></div>
        <div class="field check"><input type="checkbox" name="cv_sharing_consent" value="1" id="cvsharing"><label for="cvsharing"><strong>{{ __('ui.optional_cv') }} (politique v{{ $cvSharingPolicyVersion }})</strong><br><span class="muted">{{ $cvSharingPolicyText }}</span></label></div>
        <p class="hint">Cette autorisation est facultative, décochée par défaut et indépendante de l’acceptation des conditions générales. Vous pourrez l’accorder ou la retirer ultérieurement depuis votre espace candidat.</p>
        <button class="btn full" type="submit">{{ __('ui.create_candidate') }}</button>
    </form>
</div>
@endsection
