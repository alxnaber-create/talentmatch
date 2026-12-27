# Linktence — plan de préparation au lancement

Ce document transforme les recommandations de la revue produit en critères de réalisation et de validation. Les pilotes commerciaux, les contrôles chez l'hébergeur et les validations juridiques nécessitent des personnes, des comptes ou des environnements externes : ils ne sont pas réputés réalisés par des modifications du dépôt.

## Priorités P0 — avant toute mise en production avec des données personnelles

- [x] Corriger les références visibles « TalentMatch » repérées dans l'espace candidat et les offres.
- [x] Ajouter une base d'interface commune responsive avec focus clavier, champs et boutons de taille utilisable, et lien d'accès direct au contenu.
- [x] Ajouter une recherche d'offres candidat avec filtres par contrat, mode de travail et pays, en conservant les filtres lors de la pagination.
- [x] Afficher la couverture de la scorecard et avertir lorsque des critères non vérifiables sont exclus du calcul.
- [ ] Effectuer une revue exhaustive de toutes les références de marque dans le dépôt, les e-mails, les traductions, les métadonnées et les textes légaux.
- [x] Ajouter l'infrastructure de locale FR/EN/DE/ES, la préférence de langue, le sélecteur global et traduire la page d'accueil ainsi que les formulaires d'authentification.
- [ ] Traduire les espaces candidat, recruteur et administration, les notifications, les e-mails et les textes d'erreur ; faire valider les traductions des textes juridiques par un traducteur/conseil compétent. La page d'accueil, l'authentification, les tableaux de bord candidat/recruteur/administration, les écrans candidat de suivi des candidatures, de gestion du CV et d'évaluation linguistique, ainsi que les écrans recruteur de gestion des offres, des critères de matching et des candidatures reçues disposent désormais d'une première couverture FR/EN/DE/ES. Les écrans de facturation disposent désormais eux aussi d'une première couverture FR/EN/DE/ES, avec un test de présence des principales clés de traduction dans les quatre locales. Les e-mails et notifications de partage du CV original, les invitations d’équipe et les demandes de transfert de propriété utilisent désormais la langue préférée du destinataire (FR/EN/DE/ES). Les e-mails de vérification, les autres messages de validation et les textes juridiques doivent encore être traduits et relus.
- [ ] Tester tous les parcours d'inscription, vérification e-mail, connexion, candidature, retrait, partage CV, suppression, transfert de propriété, fermeture d'entreprise et facturation.
- [ ] Effectuer une revue sécurité indépendante des contrôles d'accès, de l'isolation multi-tenant, des téléchargements de fichiers, des sessions, des validations, des journaux et des dépendances. Une première passe du code renforce déjà les contrôles de profil candidat, les accès CV/audio, les chemins privés, les suppressions de fichiers et les cookies de session ; la revue indépendante reste à faire.
- [ ] Vérifier que les fichiers privés et les sauvegardes ne sont jamais exposés depuis le webroot et que les sauvegardes disposent d'une durée d'expiration documentée.
- [ ] Valider les mentions légales, bases légales, consentements, durées de conservation, droits des personnes, sous-traitants et transferts de données avec un conseil compétent.
- [ ] Confirmer les exigences techniques de l'hébergeur (PHP, extensions, Composer/SSH, document root Laravel, cron, stockage privé, limites d'exécution, sauvegardes et workers).

## Priorités P1 — avant l'ouverture commerciale

- [ ] Harmoniser toutes les vues sur un design system partagé : couleurs, typographie, espacements, états, tableaux, formulaires, navigation et composants.
- [ ] Auditer l'accessibilité WCAG 2.2 AA : clavier, focus, contrastes, labels, erreurs, lecteurs d'écran, zoom et mobile.
- [x] Ajouter des filtres et vues de traitement recruteur (statut, offre, évaluation). Vérifier que chaque action est compréhensible et journalisée reste à poursuivre pendant la recette.
- [ ] Tester la pertinence du matching sur un jeu de candidatures représentatif, documenter les pondérations et surveiller les biais. Les critères non vérifiés doivent rester visibles et ne pas entraîner une exclusion automatique.
- [ ] Valider les quiz et évaluations linguistiques avec des spécialistes, y compris les langues, la difficulté, la durée, la notation et les aménagements raisonnables.
- [ ] Mettre en place les e-mails transactionnels de production, la délivrabilité, le traitement des échecs et le contrôle des liens signés.
- [ ] Tester Stripe en mode test : checkout, essai de 14 jours, webhook, échec de paiement, annulation, portail client, taxes et idempotence. La synchronisation rejette désormais les métadonnées d'intervalle invalides et les événements sans identifiant d'abonnement ; les tests de régression sont ajoutés, mais la recette Stripe complète reste à faire.
- [ ] Préparer monitoring, alertes, sauvegarde/restauration, procédure d'incident, plan de rollback et runbook de déploiement.

## Priorités P2 — validation marché et amélioration continue

- [ ] Recruter au moins trois entreprises pilotes, idéalement dans le BPO/CX multilingue.
- [ ] Faire tester le produit par 10 à 15 recruteurs et un groupe de candidats dans plusieurs langues.
- [ ] Mesurer le temps de présélection, le taux d'achèvement des profils, le taux de candidatures, la qualité perçue du matching et la conversion essai-payant.
- [ ] Valider les tarifs de 39 €, 89 € et 179 € auprès des entreprises pilotes avant de les considérer comme définitifs.
- [ ] Comparer les résultats du matching à une évaluation humaine structurée et réviser les règles lorsque les écarts sont significatifs.
- [ ] Construire une boucle de retours clients et un processus de priorisation trimestriel.

## Conditions de lancement

Le lancement public ne doit pas être considéré comme prêt tant que les points P0 liés à la sécurité, à la confidentialité, aux parcours critiques et à l'infrastructure ne sont pas validés. La réussite de CI ne constitue ni un audit de sécurité ni une validation juridique.

La configuration actuelle indique une durée de conservation des preuves de consentement de 365 jours et laisse la purge automatique désactivée. Cette durée doit encore être confirmée explicitement au regard de la décision finale du responsable du traitement et validée juridiquement ; ne pas activer la purge avant cette validation.

L'hébergement O2switch n'est pas encore souscrit. Aucune configuration de production, aucun secret réel et aucune donnée personnelle de production ne doivent être ajoutés au dépôt.

## Mesures pilotes proposées

- Temps médian entre l'ouverture d'une offre et la présélection de la première liste.
- Pourcentage de profils complétés et de candidatures finalisées.
- Part des scores de matching ayant une couverture suffisante et part des critères nécessitant une revue humaine.
- Taux de concordance entre la recommandation du matching et la revue humaine structurée.
- Taux d'activation et de conversion de l'essai gratuit.
- Satisfaction recruteur et candidat, avec analyse des abandons par étape.

## État de cette livraison

Cette branche contient la première vague de corrections d'interface, de marque et de découverte d'offres, ainsi qu'une première traduction complète des parcours recruteur de gestion des offres et des candidatures. Les cases non cochées restent des tâches à réaliser ou des validations externes. Ne pas fusionner automatiquement : attendre les tests et la revue du diff.
