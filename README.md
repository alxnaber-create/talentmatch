# TalentMatch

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
Socle initial du dépôt. Les fonctionnalités métier, migrations, tests et l'installateur portable seront intégrés progressivement. Ne pas utiliser avec des données personnelles réelles avant validation complète de la sécurité et du RGPD.


## Stripe company billing

TalentMatch bills recruiter **companies**, not individual recruiter accounts. Candidate accounts remain free.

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
