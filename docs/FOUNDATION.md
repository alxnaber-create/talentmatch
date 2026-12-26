# TalentMatch — foundation métier

## Architecture actuelle
- Laravel 12 / PHP 8.2+
- MySQL 8.4 sur Laravel Cloud
- Branche de travail : development
- Production isolée sur main

## Migration métier
La migration `2026_12_26_000001_create_talentmatch_core_tables.php` ajoute :
- rôles et état des comptes utilisateurs
- entreprises et membres
- profils candidats et identité chiffrée séparée
- offres et exigences
- candidatures et événements
- documents CV avec chemins de stockage privé
- consentements de confidentialité
- intérêt recruteur, autorisations temporaires de partage CV
- notifications candidat et journal d'audit

## Important
Cette migration est un schéma de fondation, pas une application complète.
Les routes publiques, contrôleurs, validations, policies, chiffrement des identités, traitement/anonymisation réelle des CV, stockage privé, matching et tests de sécurité restent à implémenter.
Ne pas charger de données personnelles réelles avant les tests et une revue de sécurité/RGPD.
