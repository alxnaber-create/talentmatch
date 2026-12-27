@extends('layouts.app')
@section('title', __('candidate.cv_title'))
@section('content')
<div class="card">
    <span class="pill">{{ __('candidate.candidate_space') }} · {{ $profile->public_id }}</span>
    <h1 style="margin-top:14px">{{ __('candidate.cv_title') }}</h1>
    <p class="muted">{{ __('candidate.cv_formats') }}</p>
    @if(session('status'))<div class="alert" style="background:#ecfdf3;color:#027a48;padding:12px;border-radius:8px;margin:12px 0">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert" style="background:#fef3f2;color:#b42318;padding:12px;border-radius:8px;margin:12px 0">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('candidate.documents.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="field"><label for="cv">{{ __('candidate.choose_cv') }}</label><input id="cv" name="cv" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></div>
        <button class="btn" type="submit">{{ __('candidate.upload_cv') }}</button>
    </form>
    <h2 style="margin-top:28px">{{ __('candidate.uploaded_documents') }}</h2>
    @forelse($documents as $document)
        <div style="padding:15px 0;border-top:1px solid #e4e8f0;display:flex;justify-content:space-between;gap:15px;flex-wrap:wrap">
            <div><strong>{{ $document->original_filename ?: 'CV' }}</strong><p class="muted">{{ number_format($document->size_bytes / 1024, 0) }} Ko · Déposé le {{ $document->created_at->format('d/m/Y') }} · {{ __('candidate.cv_review_required') }}</p></div>
            <div style="display:flex;gap:8px;align-items:center">
                <a class="btn secondary" href="{{ route('candidate.documents.download',$document->id) }}">{{ __('candidate.download') }}</a>
                <form method="post" action="{{ route('candidate.documents.destroy',$document->id) }}" onsubmit="return confirm('{{ __('candidate.delete_cv_confirm') }}')">@csrf @method('DELETE')<button class="btn secondary" type="submit">{{ __('candidate.delete') }}</button></form>
            </div>
        </div>
    @empty
        <p class="muted">{{ __('candidate.no_cv') }}</p>
    @endforelse
</div>
@endsection
