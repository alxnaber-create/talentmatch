# TalentMatch — vérification e-mail et entreprises

## Vérification d'adresse e-mail
Les utilisateurs implémentent désormais le contrat Laravel \`MustVerifyEmail\`.
Les tableaux de bord candidat et recruteur exigent une adresse vérifiée.
Laravel envoie le lien de vérification via le mailer configuré dans l'environnement.

Avant les essais :
1. Configurer un fournisseur d'e-mail transactionnel dans Laravel Cloud.
2. Définir les variables MAIL_* fournies par ce fournisseur.
3. Déployer, puis tester l'inscription avec une boîte de réception de test.
4. Ne pas considérer une adresse comme vérifiée manuellement sans procédure contrôlée.

Les comptes de test existants dont \`email_verified_at\` est NULL devront vérifier leur adresse à leur prochaine connexion.

## Vérification des entreprises
Les entreprises sont créées en statut \`pending\`. La liste d'administration est disponible à \`/admin/entreprises\`.

Accès administrateur à double condition :
- le compte doit avoir \`account_type = admin\`;
- son adresse doit figurer dans \`TALENTMATCH_ADMIN_EMAILS\` (liste séparée par des virgules).

Aucune inscription publique ne peut créer un compte administrateur. Créer d'abord le compte nominatif via le parcours normal, vérifier son adresse, puis faire attribuer le rôle admin par un opérateur autorisé via une procédure DB contrôlée. Ajouter la même adresse dans la variable Laravel Cloud \`TALENTMATCH_ADMIN_EMAILS\`.

La décision de statut d'une entreprise est inscrite dans \`audit_logs\`.

## Middleware d'entreprise vérifiée
Le middleware \`company.verified\` est disponible pour protéger les futures actions recruteur qui créent ou publient des offres ou consultent des candidatures. Il vérifie l'appartenance active à une entreprise dont le statut est \`verified\`.

Ne pas appliquer ce middleware au tableau de bord : un recruteur en attente doit pouvoir voir le statut de son dossier.

## Limites et prochaine validation
- Le fournisseur mail n'est pas configuré par ce code : il doit être paramétré dans Laravel Cloud.
- Le rôle admin doit être attribué manuellement et de façon contrôlée.
- Ajouter des tests automatisés HTTP pour liens expirés, signatures, throttling, refus d'accès admin, isolation multi-entreprise et transitions de statut.
- Les documents juridiques et la procédure de vérification d'entreprise doivent être validés avant l'ouverture publique.
