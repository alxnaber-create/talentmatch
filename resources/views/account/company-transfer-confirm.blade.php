@extends('layouts.app')

@section('title', 'Confirmer le transfert de propriété')

@section('content')
<div class="narrow">
    <div class="card">
        <span class="pill">Confirmation de transfert</span>
        <h1 style="margin-top:14px">Accepter la propriété de l’entreprise</h1>
        <p><strong>{{ $requester->name }}</strong> vous propose de devenir propriétaire de <strong>{{ $company->name }}</strong>.</p>
        <p class="muted">En acceptant, votre rôle dans l’entreprise deviendra « propriétaire ». Les offres existantes seront rattachées à votre compte comme créateur. Cette action est enregistrée dans le journal d’audit.</p>
        <p class="muted">Vérifiez que vous êtes connecté au bon compte Linktence. Si vous ne souhaitez pas reprendre cette entreprise, quittez cette page sans confirmer.</p>

        <form method="post" action="{{ $confirmationUrl }}" style="margin-top:24px">
            @csrf
            <button class="btn full" type="submit">J’accepte de devenir propriétaire</button>
        </form>
        <p style="margin-top:16px"><a href="{{ route('account.deletion.show') }}">Annuler et revenir à mon compte</a></p>
    </div>
</div>
@endsection
