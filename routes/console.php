<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('linktence:about', function () {
    $this->info('Linktence — multilingual recruitment ATS');
})->purpose('Display Linktence project information');

Artisan::command('linktence:purge-detached-consents', function () {
    $retentionDays = config('talentmatch.consent_evidence_retention_days');
    $purgeEnabled = config('talentmatch.consent_evidence_purge_enabled', false);

    if ($purgeEnabled !== true || !is_int($retentionDays) || $retentionDays < 1) {
        $this->error('Consent evidence purge is disabled. Legal approval and LINKTENCE_CONSENT_EVIDENCE_PURGE_ENABLED=true are required before enabling it.');
        return 1;
    }

    $cutoff = now()->subDays($retentionDays);
    $deleted = DB::table('privacy_consents')
        ->whereNull('candidate_profile_id')
        ->where('purpose', 'original_cv_sharing_after_recruiter_interest')
        ->where('updated_at', '<=', $cutoff)
        ->delete();

    $this->info("{$deleted} detached consent evidence record(s) purged.");
    return 0;
})->purpose('Purge detached consent evidence after its approved retention period');

Schedule::command('linktence:retry-account-deletions')->hourly()->withoutOverlapping();

if (config('talentmatch.consent_evidence_purge_enabled', false) === true
    && is_int(config('talentmatch.consent_evidence_retention_days'))
    && config('talentmatch.consent_evidence_retention_days') > 0) {
    Schedule::command('linktence:purge-detached-consents')->daily()->withoutOverlapping();
}
