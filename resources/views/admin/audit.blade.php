@extends('layouts.app')
@section('title','Journal d’audit')
@section('content')
<div class="card"><span class="pill">Administration</span><h1 style="margin-top:14px">Journal d’audit</h1><p class="muted">Historique des actions administratives enregistrées par TalentMatch.</p>
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th align="left">Date</th><th align="left">Acteur</th><th align="left">Action</th><th align="left">Cible</th><th align="left">Détails</th></tr></thead><tbody>@forelse($logs as $log)<tr style="border-top:1px solid #e4e8f0"><td style="padding:12px 6px">{{ $log->created_at }}</td><td>{{ $log->actor_user_id ?? 'Système' }}</td><td>{{ $log->action }}</td><td>{{ $log->subject_type }} #{{ $log->subject_id }}</td><td><code>{{ $log->metadata }}</code></td></tr>@empty<tr><td colspan="5" style="padding:16px">Aucune entrée.</td></tr>@endforelse</tbody></table></div>{{ $logs->links() }}</div>
@endsection
