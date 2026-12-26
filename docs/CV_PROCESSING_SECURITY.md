# TalentMatch — traitement local et sécurisé des CV

## Règle de sécurité

Un CV original ne doit jamais être accessible à un recruteur par défaut. Le texte extrait est une donnée personnelle et reste réservé au traitement interne. L'extraction n'est pas une anonymisation.

## État actuel

- Les CV PDF et DOCX sont reçus dans le disque privé configuré par `TALENTMATCH_PRIVATE_CV_DISK`.
- Le contrôleur refuse le disque `public`, toute visibilité publique et tout pilote autre que `local`.
- `LocalCvTextExtractor` extrait localement le texte des DOCX lorsque `ZipArchive` et DOM sont disponibles.
- `CvIdentityRiskAnalyzer` compare le texte aux identifiants directs chiffrés du candidat et repère certaines formes d'e-mail, de téléphone et d'URL. Un résultat sans alerte reste soumis à une revue humaine ; il ne constitue jamais une validation automatique.
- Les PDF retournent volontairement `review_required` avec le code `pdf_parser_not_configured`.
- Les documents vides, scannés ou dont le texte extrait est trop court restent en revue.
- Le service ne crée pas de fichier anonymisé, ne modifie pas le statut de la base et n'accorde aucun droit recruteur.

## Étapes nécessaires avant toute publication recruteur

1. Installer et valider un parseur PDF local compatible avec PHP 8.2+ et l'hébergement mutualisé.
2. Contrôler les archives DOCX (taille, nombre d'entrées, XML, entités externes et fichiers incorporés).
3. Étendre l'analyse des identifiants directs et indirects à toutes les parties du document, y compris en-têtes, pieds de page, commentaires, images et métadonnées. L'analyseur actuel ne couvre qu'une partie du texte extrait.
4. Produire un nouveau fichier anonymisé (PDF/DOCX), sans jamais écraser l'original.
5. Contrôler le fichier généré : extraction secondaire, recherche de données identifiantes et validation humaine.
6. N'autoriser le recruteur qu'à consulter le fichier anonymisé validé. En cas de doute, maintenir le blocage.
7. Ajouter des tests d'isolation multi-tenant, de fichiers malformés, de contenu scanné, de fuite de métadonnées et d'accès direct.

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
