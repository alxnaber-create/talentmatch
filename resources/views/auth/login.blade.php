@extends('layouts.app')
@section('title', __('ui.login_title'))
@section('content')
<div class="card narrow">
    <h1>{{ __('ui.login_title') }}</h1>
    <p class="muted">{{ __('ui.login_intro') }}</p>
    @if($errors->any())<div class="alert" role="alert" style="background:#fef3f2;color:#b42318">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <div class="field"><label for="email">{{ __('ui.email') }}</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
        <div class="field"><label for="password">{{ __('ui.password') }}</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
        <div class="field check"><input type="checkbox" name="remember" id="remember"><label for="remember">{{ __('ui.remember') }}</label></div>
        <button class="btn full" type="submit">{{ __('ui.sign_in') }}</button>
    </form>
    <p class="hint">{{ __('ui.no_account') }} <a href="{{ route('register.candidate') }}">{{ __('ui.candidate') }}</a> · <a href="{{ route('register.recruiter') }}">{{ __('ui.recruiter') }}</a></p>
</div>
@endsection
