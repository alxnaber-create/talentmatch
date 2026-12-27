<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title', 'Linktence') · Linktence</title>
<style>
:root {
    color-scheme: light;
    --ink: #172033;
    --muted: #667085;
    --brand: #4267e8;
    --brand-strong: #2948b7;
    --brand-soft: #eef2ff;
    --line: #e4e8f0;
    --surface: #ffffff;
    --canvas: #f5f7fb;
    --success-bg: #ecfdf3;
    --success-ink: #027a48;
    --danger-ink: #b42318;
    --radius: 16px;
    --shadow-card: 0 8px 30px rgb(23 32 51 / 5%);
}
* { box-sizing: border-box; }
html { min-width: 320px; scroll-behavior: smooth; }
body {
    margin: 0;
    background: var(--canvas);
    color: var(--ink);
    font: 15px/1.55 Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
}
a { color: var(--brand-strong); text-decoration-thickness: .08em; text-underline-offset: .18em; }
a:hover { color: var(--brand); }
a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
    outline: 3px solid rgb(66 103 232 / 35%);
    outline-offset: 2px;
}
.skip-link {
    position: absolute; z-index: 20; left: 12px; top: -60px;
    padding: 10px 14px; border-radius: 8px; background: var(--ink); color: #fff;
}
.skip-link:focus { top: 10px; }
.nav {
    min-height: 72px; background: var(--surface); border-bottom: 1px solid var(--line);
    display: flex; align-items: center; justify-content: space-between;
    gap: 20px; padding: 12px max(24px, calc((100% - 1120px) / 2));
}
.brand { font-size: 25px; font-weight: 850; letter-spacing: -1.3px; color: var(--ink); text-decoration: none; white-space: nowrap; }
.brand span { color: var(--brand); }
.navlinks { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
.navlinks form { margin: 0; }\n.locale-switch { display: inline-flex; gap: 7px; padding-left: 8px; border-left: 1px solid var(--line); }\n.locale-switch form { margin: 0; }\n.locale-button { border: 0; padding: 2px; background: transparent; color: var(--brand-strong); font: inherit; font-size: 12px; font-weight: 750; cursor: pointer; }\n.locale-button[aria-current=true] { color: var(--ink); text-decoration: underline; text-underline-offset: 4px; }
.wrap { width: min(1120px, 100%); margin: 40px auto; padding: 0 24px; }
.card {
    background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius);
    padding: 28px; box-shadow: var(--shadow-card);
}
.narrow { max-width: 620px; margin: 0 auto; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(230px, 100%), 1fr)); gap: 18px; }
.field { min-width: 0; margin: 17px 0; }
.field label { display: block; font-weight: 650; margin-bottom: 7px; }
.field input, .field select, .field textarea, select, textarea {
    max-width: 100%; padding: 12px 13px; border: 1px solid #cfd6e2; border-radius: 9px;
    font: inherit; background: var(--surface); color: var(--ink);
}
.field input:not([type=checkbox]), .field select, .field textarea { width: 100%; }
textarea { width: 100%; min-height: 110px; resize: vertical; }
input[type=checkbox], input[type=radio] { width: 18px; height: 18px; accent-color: var(--brand); }
.hint, .muted { color: var(--muted); }
.btn {
    min-height: 44px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid transparent; border-radius: 9px; padding: 10px 17px;
    background: var(--brand); color: #fff; font: inherit; font-weight: 700;
    text-align: center; cursor: pointer; text-decoration: none;
}
.btn:hover { background: var(--brand-strong); color: #fff; }
.btn.secondary, .btn.btn-secondary { background: var(--brand-soft); color: var(--brand-strong); }
.btn.secondary:hover, .btn.btn-secondary:hover { background: #e0e7ff; }
.btn.full { width: 100%; }
.error { color: var(--danger-ink); font-size: 13px; margin-top: 5px; }
.alert { padding: 12px 15px; border-radius: 10px; background: var(--success-bg); color: var(--success-ink); margin-bottom: 18px; }
.check { display: flex; gap: 10px; align-items: flex-start; }
.check input { flex: 0 0 auto; margin-top: 5px; }
.pill { display: inline-flex; align-items: center; background: var(--brand-soft); color: var(--brand-strong); border-radius: 999px; padding: 5px 10px; font-size: 12px; font-weight: 700; }
h1 { font-size: clamp(27px, 4vw, 34px); line-height: 1.15; letter-spacing: -1px; margin: 0 0 8px; }
h2 { font-size: 21px; line-height: 1.3; margin: 0 0 12px; }
h3 { font-size: 17px; line-height: 1.35; }
table { width: 100%; border-collapse: collapse; }
th, td { padding: 10px 12px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
th { color: var(--muted); font-size: 13px; }
@media (max-width: 720px) {
    .nav { align-items: flex-start; flex-direction: column; padding: 14px 18px; }
    .navlinks { width: 100%; gap: 10px 14px; }
    .navlinks form { display: inline-flex; }
    .wrap { margin: 22px auto; padding: 0 14px; }
    .card { padding: 20px; border-radius: 13px; }
}
@media (prefers-reduced-motion: reduce) {
    html { scroll-behavior: auto; }
    *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }
}
</style></head><body>
<a class="skip-link" href="#main-content">Aller au contenu</a>
<header class="nav"><a class="brand" href="{{ route('home') }}">Link<span>tence</span></a><nav class="navlinks">
@auth
@if(auth()->user()->account_type === 'admin')
<a href="{{ route('admin.dashboard') }}">{{ __('ui.admin') }}</a><a href="{{ route('admin.users.index') }}">{{ __('ui.users') }}</a><a href="{{ route('admin.companies.index') }}">{{ __('ui.companies') }}</a><a href="{{ route('admin.offers.index') }}">{{ __('ui.offers') }}</a><a href="{{ route('admin.audit.index') }}">{{ __('ui.audit') }}</a>
@endif
@if(in_array(auth()->user()->account_type, ['candidate', 'recruiter'], true))<a href="{{ route('account.deletion.show') }}">{{ __('ui.privacy') }}</a>@endif
<span class="muted">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}">@csrf<button class="btn secondary" type="submit">{{ __('ui.logout') }}</button></form>
@else
<a href="{{ route('login') }}">{{ __('ui.login') }}</a><a href="{{ route('register.candidate') }}">{{ __('ui.candidate') }}</a><a href="{{ route('register.recruiter') }}">{{ __('ui.recruiter') }}</a>
@endauth
<span class="locale-switch" aria-label="{{ __('ui.language') }}">@foreach(['fr'=>'FR','en'=>'EN','de'=>'DE','es'=>'ES'] as $locale=>$label)<form method="post" action="{{ route('locale.switch', $locale) }}">@csrf<button type="submit" class="locale-button" lang="{{ $locale }}" aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">{{ $label }}</button></form>@endforeach</span>
</nav></header>
<main id="main-content" class="wrap" tabindex="-1">@if(session('status'))<div class="alert">{{ session('status') }}</div>@endif @yield('content')</main></body></html>