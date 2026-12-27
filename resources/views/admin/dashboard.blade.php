@extends('layouts.app')
@section('title', __('admin.administration'))
@section('content')
<div class="card">
    <span class="pill">{{ __('admin.administration') }} Linktence</span>
    <h1 style="margin-top:14px">{{ __('admin.overview') }}</h1>
    <p class="muted">{{ __('admin.operations') }}</p>
    <p style="margin-top:16px"><a class="btn btn-secondary" href="{{ route('admin.cv-reviews.index') }}">{{ __('admin.review_pending_cvs') }} →</a></p>
    <div class="grid" style="margin-top:24px">
        @foreach([[__('admin.users'),$stats['users']],[__('admin.candidates'),$stats['candidates']],[__('admin.recruiters'),$stats['recruiters']],[__('admin.companies_pending'),$stats['companies_pending']],[__('admin.companies_verified'),$stats['companies_verified']],[__('admin.offers'),$stats['offers']],[__('admin.applications'),$stats['applications']]] as [$label,$value])
            <div style="background:#f7f8fc;border:1px solid #e4e8f0;border-radius:12px;padding:18px"><div class="muted">{{ $label }}</div><div style="font-size:30px;font-weight:800">{{ number_format($value, 0, ',', ' ') }}</div></div>
        @endforeach
    </div>
</div>
<div class="grid" style="margin-top:20px">
    <div class="card"><h2>{{ __('admin.recent_users') }}</h2>@forelse($recentUsers as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->name }}</strong><br><span class="muted">{{ $item->email }} · {{ $item->account_type }} · {{ $item->status }}</span></p>@empty<p class="muted">{{ __('admin.none_users') }}</p>@endforelse<a href="{{ route('admin.users.index') }}">{{ __('admin.manage_users') }} →</a></div>
    <div class="card"><h2>{{ __('admin.recent_companies') }}</h2>@forelse($recentCompanies as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->name }}</strong><br><span class="muted">{{ $item->country_code }} · {{ $item->status }}</span></p>@empty<p class="muted">{{ __('admin.no_companies') }}</p>@endforelse<a href="{{ route('admin.companies.index') }}">{{ __('admin.verify_companies') }} →</a></div>
</div>
<div class="card" style="margin-top:20px"><h2>{{ __('admin.recent_admin_actions') }}</h2>@forelse($recentAudit as $item)<p style="border-top:1px solid #e4e8f0;padding-top:10px"><strong>{{ $item->action }}</strong> · {{ $item->created_at }}</p>@empty<p class="muted">{{ __('admin.no_actions') }}</p>@endforelse<a href="{{ route('admin.audit.index') }}">{{ __('admin.audit_log') }} →</a></div>
@endsection
