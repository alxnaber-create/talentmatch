# TalentMatch — back-office administrateur

## Accès
- URL : \`/admin\`
- Middleware : session authentifiée + adresse e-mail vérifiée + rôle \`admin\` + adresse présente dans \`TALENTMATCH_ADMIN_EMAILS\`.
- Aucun parcours d'inscription publique ne crée un compte administrateur.

## Modules livrés
- Tableau de bord : volumes utilisateurs, candidats, recruteurs, entreprises en attente/vérifiées, offres et candidatures.
- Utilisateurs : recherche, filtre par type, suspension et réactivation.
- Entreprises : liste et changement de statut (pending, verified, rejected, suspended).
- Offres : recherche, modération (draft, published, paused, closed, rejected). Une offre ne peut pas être publiée si son entreprise n'est pas vérifiée.
- Journal d'audit : historique des actions administratives.

## Créer le premier administrateur
1. Créer un compte normal avec l'adresse e-mail d'administration.
2. Vérifier cette adresse depuis le lien reçu par e-mail.
3. Dans Laravel Cloud > environnement > Commands, exécuter :
   \`php artisan talentmatch:make-admin admin@example.com\`
4. Confirmer l'opération dans le terminal.
5. Dans les variables d'environnement Laravel Cloud, définir :
   \`TALENTMATCH_ADMIN_EMAILS=admin@example.com\`
6. Déployer/redémarrer l'environnement, puis se connecter à nouveau et ouvrir \`/admin\`.

Remplacer l'adresse d'exemple par l'adresse réelle. Ne jamais publier cette variable dans Git.

## Sécurité
- Les actions de changement de statut écrivent une entrée dans \`audit_logs\`.
- Les comptes administrateurs ne peuvent pas être suspendus depuis l'écran utilisateurs.
- Une entreprise non vérifiée ne peut pas avoir une offre publiée par l'interface d'administration.
- Le rôle admin est attribué uniquement par commande serveur, pas par formulaire.
- Les pages administrateur ne doivent pas afficher les identités candidates, les CV originaux ou les audios. Ces données restent protégées par des autorisations séparées.

## Limites de cette première version
- Pas encore de gestion des demandes RGPD : aucune table \`privacy_requests\` n'existe dans le schéma actuel.
- Pas de revue des CV ou des audios dans l'administration.
- Pas de gestion fine des permissions admin par sous-rôle.
- Ajouter des tests automatisés avant toute mise en production publique.
