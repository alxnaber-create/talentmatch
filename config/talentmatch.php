<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Administrative access
    |--------------------------------------------------------------------------
    | Set TALENTMATCH_ADMIN_EMAILS in Laravel Cloud to a comma-separated list
    | of trusted administrator email addresses. Never expose admin signup.
    */
    'admin_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TALENTMATCH_ADMIN_EMAILS', ''))
    ))),
    'private_cv_disk' => env('TALENTMATCH_PRIVATE_CV_DISK', 'local'),
];
