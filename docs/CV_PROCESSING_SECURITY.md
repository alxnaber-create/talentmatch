# TalentMatch — traitement local et sécurisé des CV

## Règle de sécurité

Un CV original ne doit jamais être accessible à un recruteur par défaut. Le texte extrait est une donnée personnelle et reste réservé au traitement interne. L'extraction n'est pas une anonymisation.

## État actuel

- Les CV PDF et DOCX sont reçus dans le disque privé configuré par `TALENTMATCH_PRIVATE_CV_DISK`.
- Le contrôleur refuse le disque `public`, toute visibilité publique et tout pilote autre que `local`.
- `LocalCvTextExtractor` extrait localement le texte des DOCX lorsque `ZipArchive` et DOM sont disponibles.
- `CvIdentityRiskAnalyzer` compare le texte aux identifiants directs chiffrés du candidat et repère certaines formes d'e-mail, de téléphone et d'URL. Un résultat sans alerte reste soumis à une revue humaine ; il ne constitue jamais une validation automatique.
- `DocxAnonymizedDraftGenerator` peut reconstruire un DOCX de travail dans le stockage privé, en remplaçant les identifiants directs connus et certaines formes d'e-mail, de téléphone et d'URL. Il ne modifie pas le CV original, ne met pas à jour la base et ne donne aucun accès recruteur.
- Les PDF retournent volontairement `review_required` avec le code `pdf_parser_not_configured`.
- Les documents vides, scannés ou dont le texte extrait est trop court restent en revue.
- Le service ne crée pas de fichier anonymisé, ne modifie pas le statut de la base et n'accorde aucun droit recruteur.

## Étapes nécessaires avant toute publication recruteur

1. Installer et valider un parseur PDF local compatible avec PHP 8.2+ et l'hébergement mutualisé.
2. Contrôler les archives DOCX (taille, nombre d'entrées, XML, entités externes et fichiers incorporés).
3. Étendre l'analyse des identifiants directs et indirects à toutes les parties du document, y compris en-têtes, pieds de page, commentaires, images et métadonnées. L'analyseur actuel ne couvre qu'une partie du texte extrait.
4. Le générateur actuel peut produire un brouillon DOCX minimal à partir du texte extrait, sans conserver les métadonnées d'origine. Il ne traite pas encore les PDF.
5. Le brouillon peut omettre les tableaux, en-têtes, pieds de page, images, commentaires et objets intégrés ; il doit donc rester privé et être contrôlé humainement.
6. Contrôler le fichier généré : extraction secondaire, recherche de données identifiantes, inspection de toutes les pages et validation humaine.
7. N'autoriser le recruteur qu'à consulter un fichier explicitement validé par une personne habilitée, via une action serveur auditée. En cas de doute, maintenir le blocage.
8. Ajouter des tests d'isolation multi-tenant, de fichiers malformés, de contenu scanné, de fuite de métadonnées et d'accès direct.

## Codes de revue actuels

- `source_missing`
- `zip_extension_unavailable`
- `invalid_docx_archive`
- `docx_content_missing_or_too_large`
- `invalid_docx_xml`
- `pdf_parser_not_configured`
- `unsupported_format`
- `insufficient_text_or_scanned_document`
- `local_extraction_failed`
- `identity_record_missing`

## Exploitation

L'extracteur est un service interne et n'est pas encore branché à un traitement automatique à l'upload. Cette séparation est intentionnelle : aucune extraction incertaine ne doit conduire à un document visible par une entreprise. Le traitement synchrone d'un CV volumineux sur hébergement mutualisé doit être évité ; une file de tâches peut être ajoutée si l'hébergeur fournit un worker fiable, sinon une revue manuelle est préférable.
