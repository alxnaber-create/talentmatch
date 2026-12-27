<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Administrative access
    |--------------------------------------------------------------------------
    | Set LINKTENCE_ADMIN_EMAILS to a comma-separated list of trusted administrator
    | email addresses. The previous TALENTMATCH_ADMIN_EMAILS name remains supported.
    | Never expose admin signup.
    */
    'admin_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('LINKTENCE_ADMIN_EMAILS', env('TALENTMATCH_ADMIN_EMAILS', '')))
    ))),
    'private_cv_disk' => env('LINKTENCE_PRIVATE_CV_DISK', env('TALENTMATCH_PRIVATE_CV_DISK', 'local')),

    // Proposed one-year target retention period; this value alone never enables deletion.
    'consent_evidence_retention_days' => (int) env('LINKTENCE_CONSENT_EVIDENCE_RETENTION_DAYS', 365),

    // Keep false until the data controller has formally approved the retention policy.
    'consent_evidence_purge_enabled' => filter_var(
        env('LINKTENCE_CONSENT_EVIDENCE_PURGE_ENABLED', false),
        FILTER_VALIDATE_BOOLEAN
    ),

    'billing' => [
        'trial_days' => 14,
        'plans' => [
            'free' => ['name' => 'Free', 'monthly_amount' => 0, 'annual_amount' => 0, 'max_members' => 1, 'max_active_offers' => 1],
            'starter' => ['name' => 'Starter', 'monthly_amount' => 3900, 'annual_amount' => 39000, 'max_members' => 3, 'max_active_offers' => 3],
            'growth' => ['name' => 'Growth', 'monthly_amount' => 8900, 'annual_amount' => 89000, 'max_members' => 10, 'max_active_offers' => 10],
            'business' => ['name' => 'Business', 'monthly_amount' => 17900, 'annual_amount' => 179000, 'max_members' => 25, 'max_active_offers' => 30],
        ],
        'price_ids' => [
            'starter' => ['monthly' => env('STRIPE_PRICE_STARTER_MONTHLY'), 'yearly' => env('STRIPE_PRICE_STARTER_YEARLY')],
            'growth' => ['monthly' => env('STRIPE_PRICE_GROWTH_MONTHLY'), 'yearly' => env('STRIPE_PRICE_GROWTH_YEARLY')],
            'business' => ['monthly' => env('STRIPE_PRICE_BUSINESS_MONTHLY'), 'yearly' => env('STRIPE_PRICE_BUSINESS_YEARLY')],
        ],
    ],
];
