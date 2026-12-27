# Linktence

Plateforme ATS SaaS multilingue pour candidats et recruteurs.

## Stack cible
- Laravel 12 / PHP 8.2+
- MySQL 8 ou MariaDB compatible
- Blade et CSS précompilé
- Hébergement mutualisé compatible PHP pour la distribution portable

## Principes produit
- Espaces candidat et recruteur séparés
- Français, anglais, allemand et espagnol
- CV original conservé dans un stockage privé
- CV pseudonymisé avant consultation recruteur
- Matching déterministe, explicable et soumis à validation humaine
- Aucun service d'IA externe
- Isolation multi-entreprise et journalisation des accès

## État
Le dépôt contient le socle applicatif, les fonctionnalités métier et les tests automatisés. La mise en production reste conditionnée à la configuration de l'hébergement, aux vérifications opérationnelles, à la validation de sécurité et à la documentation RGPD.


## Stripe company billing

Linktence bills recruiter **companies**, not individual recruiter accounts. Candidate accounts remain free.

### Commercial plans

All prices are exclusive of VAT. Annual prices include two free months.

| Plan | Monthly | Annual | Team members | Active offers |
| --- | ---: | ---: | ---: | ---: |
| Free | €0 | €0 | 1 | 1 |
| Starter | €39 | €390 | 3 | 3 |
| Growth | €89 | €890 | 10 | 10 |
| Business | €179 | €1,790 | 25 | 30 |
| Enterprise | Custom | Custom | Custom | Custom |

Paid plans start with a 14-day Stripe trial without requiring a payment method at signup. The trial is attached to the selected Stripe subscription; if no payment method is added before the trial ends, Stripe cancels the subscription. The Free plan is the default when a company has no active paid subscription.

### Stripe setup

1. Create one Stripe Product for each paid plan (Starter, Growth, Business).
2. Create six recurring EUR Prices: monthly and yearly for each plan. Configure the yearly prices at ten times the monthly price.
3. Add the API credentials and Price IDs from Stripe to the deployment environment using the variables listed in `.env.example`.
4. In Stripe Workbench / Developers, register the endpoint `https://YOUR-DOMAIN/stripe/webhook` and subscribe to:
   - `customer.subscription.created`
   - `customer.subscription.updated`
   - `customer.subscription.deleted`
   - `invoice.payment_failed`
5. Set `STRIPE_WEBHOOK_SECRET` to the signing secret for that endpoint.
6. Configure the Stripe Customer Portal in the Stripe Dashboard (subscription changes and cancellation). The integration does not calculate VAT unless Stripe Tax is enabled and `STRIPE_AUTOMATIC_TAX=true` is set in the deployment environment. Before going live in the EU, configure Stripe Tax, verify the business tax registrations, and create prices with the intended exclusive-tax behavior. Otherwise, tax is not added automatically at Checkout.
7. Run `php artisan migrate --force` during deployment, then refresh cached configuration if config caching is enabled.

The webhook verifies the Stripe signature and timestamp, stores event IDs for idempotency, and synchronizes subscription status and period dates. Do not mark an account as paid based on the browser success redirect: the signed webhook is authoritative.

The integration uses Laravel's HTTP client and Stripe's REST API; no Node.js runtime or Stripe PHP SDK is required. Stripe Checkout and the Customer Portal are hosted by Stripe. Never commit live or test secret keys to the repository.

## Account deletion and privacy

Authenticated users can open `/compte/suppression` to review and request account deletion. The request requires the current password and invalidates active sessions.

- Candidate accounts: the candidate profile, identity, CV files, anonymized CV files and language-assessment audio are erased from the active system. Applications remain for the employer's justified recruitment-history purposes, but their candidate-profile foreign key is set to null. Free-text notes, event metadata, individual scorecard values, scorecard breakdowns, language-review scores and assessed language levels are cleared; only necessary status history and non-identifying recruitment metrics remain. This removes Linktence's direct profile link, but contextual re-identification using information held separately by an employer cannot be ruled out.
- Minimal consent evidence is detached from the candidate profile; IP hashes and copied policy text are removed. The remaining purpose, policy version/hash, grant/withdrawal state, timestamps and capture method are retained only as evidence of the authorization decision. The proposed technical retention target is one year (365 days), configured by default as `LINKTENCE_CONSENT_EVIDENCE_RETENTION_DAYS=365`. This is a policy proposal, not a conclusion that one year is automatically lawful or necessary. The purge remains disabled by default through `LINKTENCE_CONSENT_EVIDENCE_PURGE_ENABLED=false`. Before production, the data controller must document the applicable legal basis, necessity, access restrictions and approved retention period. Only after that approval may the explicit enablement flag be changed to `true`; both a positive retention period and this flag are required for the daily scheduler and command to operate. This technical guard does not itself establish a lawful retention period.
- Recruiter owners must transfer company ownership to an active verified teammate or close the company before deleting their personal account. A transfer request sends a signed, 48-hour confirmation link to the successor. Opening the link only displays a confirmation page; ownership, offer creator references and membership roles change only after the successor signs in with the invited account and explicitly submits the acceptance form. A company with an active/trialing/past-due Stripe subscription cannot be closed until cancellation is confirmed by Stripe.
- Recruiter user rows are retained as non-login tombstones only where restrictive historical foreign keys still require them; names, email addresses, password access and active memberships are removed.
- Closed companies retain a tombstoned creator reference; offers are closed, team memberships disabled and CV access revoked.
- File cleanup failures are recorded without restoring the deleted account. Storage I/O runs outside database transactions. A short database lease prevents concurrent workers from processing the same record; abandoned processing leases become eligible for retry after one hour. Retry them with `php artisan linktence:retry-account-deletions`.
- Detached consent evidence can be purged after its approved retention period with `php artisan linktence:purge-detached-consents`. It is intentionally disabled until the data controller approves the policy and `LINKTENCE_CONSENT_EVIDENCE_PURGE_ENABLED=true` is explicitly configured. The proposed retention period defaults to 365 days (one year), but that value alone does not activate the purge.

### Shared-hosting scheduler

The application schedules the private-file cleanup retry hourly. Configure the hosting cron to run Laravel's scheduler once per minute:

```cron
* * * * * cd /path/to/linktence && php artisan schedule:run >> /dev/null 2>&1
```

The account deletion record temporarily retains private storage paths only while cleanup is pending; paths are cleared after successful deletion. Configure backup rotation and expiry separately: removing a file from the active storage disk does not erase historical backup copies. Set and publish retention periods only after reviewing the applicable legal and contractual obligations.


### Private storage requirements for account deletion

The account-deletion cleanup worker currently supports Laravel filesystem disks whose configured driver is `local` only. Configure candidate CVs and language-assessment audio on local storage for this deployment. References to S3 or another remote driver are deliberately not deleted by this worker: they remain recorded as pending cleanup and require a compatible storage adapter or an operator-led deletion procedure before the deletion record can be completed. Do not treat a pending cleanup record as proof that every stored copy has been erased. The storage adapter must be extended and tested before enabling remote private storage in production.
