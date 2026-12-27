@extends('layouts.app')

@section('title', 'Suppression du compte')

@section('content')
<div class="narrow">
    <div class="card">
        <span class="pill">Confidentialité et données personnelles</span>
        <h1 style="margin-top:14px">Supprimer mon compte</h1>
        <p class="muted">Vous pouvez demander la suppression de votre compte Linktence. Cette opération est irréversible pour vos accès personnels.</p>

        @if($user->account_type === 'recruiter' && $companies->isNotEmpty())
            <h2 style="margin-top:28px">Entreprises dont vous êtes propriétaire</h2>
            <p class="muted">Avant la suppression de votre compte, chaque entreprise doit être transférée à un membre actif ou fermée. Le membre choisi recevra un e-mail et devra accepter le transfert dans les 48 heures. Une entreprise avec un abonnement payant actif doit d’abord être résiliée dans le portail de facturation.</p>
            @foreach($companies as $company)
                <section style="border:1px solid var(--line);border-radius:12px;padding:18px;margin:16px 0">
                    <h2>{{ $company->name }}</h2>
                    <p class="muted">Statut : {{ $company->status }} · Abonnement : {{ $company->subscription?->status ?? 'aucun' }}</p>
                    @php($successors = $company->members->where('status', 'active')->where('user_id', '!=', $user->id)->filter(fn($member) => $member->user && $member->user->status === 'active' && $member->user->account_type === 'recruiter' && $member->user->email_verified_at))
                    @if($successors->isNotEmpty())
                        <form method="post" action="{{ route('account.company.transfer', $company->id) }}">
                            @csrf
                            <div class="field">
                                <label for="successor-{{ $company->id }}">Proposer le transfert de propriété à</label>
                                <select id="successor-{{ $company->id }}" name="successor_user_id" required>
                                    <option value="">Choisir un membre actif</option>
                                    @foreach($successors as $member)
                                        <option value="{{ $member->user_id }}">{{ $member->user->name }} ({{ $member->user->email }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field"><label for="transfer-password-{{ $company->id }}">Confirmez votre mot de passe</label><input id="transfer-password-{{ $company->id }}" name="current_password" type="password" autocomplete="current-password" required></div>
                            <button class="btn secondary" type="submit">Envoyer la demande de transfert</button>
                        </form>
                    @else
                        <p class="muted">Aucun autre membre actif ne peut reprendre cette entreprise.</p>
                    @endif

                    @if(!$successors->isNotEmpty())
                        <form method="post" action="{{ route('account.company.close', $company->id) }}" style="margin-top:14px" onsubmit="return confirm('Fermer définitivement l’espace de cette entreprise ? Les offres et accès seront désactivés.');">
                            @csrf
                            <div class="field"><label for="close-password-{{ $company->id }}">Confirmez votre mot de passe</label><input id="close-password-{{ $company->id }}" name="current_password" type="password" autocomplete="current-password" required></div>
                            <button class="btn secondary" type="submit">Fermer cette entreprise</button>
                        </form>
                    @else
                        <p class="hint" style="margin-top:12px">Le transfert reste en attente jusqu’à l’acceptation du membre choisi. Si vous souhaitez fermer l’entreprise plutôt que la transférer, retirez d’abord les autres membres actifs.</p>
                    @endif
                </section>
            @endforeach
        @endif

        <h2 style="margin-top:28px">Ce qui se passera</h2>
        <ul>
            <li>Vos sessions seront invalidées et votre compte ne pourra plus être utilisé.</li>
            <li>Vos coordonnées et votre identité de profil seront supprimées.</li>
            <li>Vos CV, fichiers audio et versions anonymisées seront supprimés du stockage privé.</li>
            <li>Les accès aux CV originaux seront révoqués.</li>
            <li>Vos candidatures seront conservées sous une forme anonymisée lorsque cela est nécessaire et justifié.</li>
            <li>Une trace non identifiante de version et de date de consentement, ainsi que certaines traces de sécurité ou pièces comptables, pourra être conservée si une base légale le permet ou l’exige. L’historique de candidature reste sans lien direct vers le profil, mais une réidentification contextuelle à partir d’informations détenues séparément par une entreprise ne peut pas être totalement exclue.</li>
        </ul>
        <p class="muted">La suppression des fichiers dans les sauvegardes suit le cycle de vie documenté des sauvegardes. Une copie téléchargée par un recruteur avant révocation ne peut pas être récupérée par Linktence.</p>

        <form method="post" action="{{ route('account.destroy') }}" style="margin-top:24px" onsubmit="return confirm('Confirmez-vous la suppression irréversible de votre compte Linktence ?');">
            @csrf
            @method('DELETE')
            <div class="field">
                <label for="current_password">Confirmez votre mot de passe</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                @error('current_password')<div class="error">{{ $message }}</div>@enderror
            </div>
            @error('successor_user_id')<div class="error">{{ $message }}</div>@enderror
            <button class="btn full" type="submit" style="background:#b42318">Supprimer définitivement mon compte</button>
        </form>
    </div>
</div>
@endsection
