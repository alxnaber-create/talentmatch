@extends('layouts.app')
@section('title','Mes notifications')
@section('content')
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div>
            <span class="pill">Espace candidat</span>
            <h1 style="margin-top:14px">Mes notifications</h1>
            <p class="muted">Retrouvez les informations importantes concernant vos candidatures et vos données.</p>
        </div>
        <a class="btn secondary" href="{{ route('candidate.dashboard') }}">Retour au tableau de bord</a>
    </div>

    @forelse($notifications as $notification)
        <article style="border-top:1px solid var(--border, #e5e7eb);padding:18px 0;display:flex;justify-content:space-between;gap:16px;align-items:flex-start">
            <div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <strong>{{ $notification->title }}</strong>
                    @if(!$notification->read_at)
                        <span class="pill">Non lue</span>
                    @endif
                </div>
                <p style="margin:8px 0">{{ $notification->body }}</p>
                <p class="muted" style="margin:0">{{ $notification->created_at?->format('d/m/Y à H:i') }}</p>
            </div>
            @if(!$notification->read_at)
                <form method="post" action="{{ route('candidate.notifications.read', $notification->id) }}">
                    @csrf
                    <button class="btn secondary" type="submit">Marquer comme lue</button>
                </form>
            @endif
        </article>
    @empty
        <p class="muted" style="margin-top:24px">Vous n’avez pas encore de notification.</p>
    @endforelse

    <div style="margin-top:16px">{{ $notifications->links() }}</div>
</div>
@endsection
