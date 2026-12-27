<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CandidateDocument;
use App\Models\CandidateProfile;
use App\Models\PrivacyConsent;
use App\Notifications\OriginalCvSharedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Notification;
use Throwable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvSharingService
{
    public const PURPOSE = 'original_cv_sharing_after_recruiter_interest';
    public const GRANT_DAYS = 7;

    public function registerInterest(Application $application, int $companyId, int $recruiterId): bool
    {
        $notificationDetails = null;
        $granted = DB::transaction(function () use ($application, $companyId, $recruiterId, &$notificationDetails) {
            $application = Application::query()->with('jobOffer')->lockForUpdate()->findOrFail($application->id);
            abort_unless($application->jobOffer?->company_id === $companyId, 404);
            abort_if($application->withdrawn_at || $application->status === 'withdrawn', 422);

            $interest = DB::table('recruiter_interests')->where('application_id', $application->id)
                ->where('company_id', $companyId)->first();

            if (!$interest) {
                DB::table('recruiter_interests')->insert([
                    'application_id' => $application->id,
                    'company_id' => $companyId,
                    'recruiter_user_id' => $recruiterId,
                    'created_at' => now(),
                ]);
            }

            $consent = DB::table('privacy_consents')
                ->where('candidate_profile_id', $application->candidate_profile_id)
                ->where('purpose', self::PURPOSE)
                ->where('policy_version', PrivacyConsent::CV_SHARING_POLICY_VERSION)
                ->where('policy_text', PrivacyConsent::CV_SHARING_POLICY_TEXT)
                ->where('policy_hash', PrivacyConsent::currentPolicyHash())
                ->where('granted', true)->whereNull('withdrawn_at')
                ->latest('granted_at')->first();

            $document = CandidateDocument::query()
                ->where('candidate_profile_id', $application->candidate_profile_id)
                ->where('document_type', 'cv')->latest()->first();

            if (!$consent || !$document || !$document->original_path) {
                DB::table('audit_logs')->insert([
                    'actor_user_id' => $recruiterId, 'company_id' => $companyId,
                    'action' => 'recruiter.original_cv_interest_recorded_without_grant',
                    'subject_type' => 'application', 'subject_id' => $application->id,
                    'metadata' => json_encode(['consent_active' => (bool) $consent], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
                return false;
            }

            $existing = DB::table('candidate_cv_access_grants')
                ->where('application_id', $application->id)->where('company_id', $companyId)->first();

            $sameActiveGrant = $existing
                && (int) $existing->candidate_document_id === (int) $document->id
                && !$existing->revoked_at
                && now()->lt($existing->expires_at);

            if ($sameActiveGrant) {
                $expiresAt = $existing->expires_at;
                $newGrant = false;
            } else {
                $expiresAt = now()->addDays(self::GRANT_DAYS);
                DB::table('candidate_cv_access_grants')->updateOrInsert(
                    ['application_id' => $application->id, 'company_id' => $companyId],
                    [
                        'candidate_profile_id' => $application->candidate_profile_id,
                        'candidate_document_id' => $document->id,
                        'granted_by_user_id' => $recruiterId,
                        'granted_at' => now(),
                        'expires_at' => $expiresAt,
                        'revoked_at' => null,
                        'grant_reason' => 'candidate_pre_authorized_interest',
                        'updated_at' => now(), 'created_at' => $existing->created_at ?? now(),
                    ]
                );
                $newGrant = true;
            }

            if ($newGrant) {
                $companyName = DB::table('companies')->where('id', $companyId)->value('name');
                $jobTitle = $application->jobOffer?->title;
                $candidateLocale = DB::table('candidate_profiles')
                    ->join('users', 'users.id', '=', 'candidate_profiles.user_id')
                    ->where('candidate_profiles.id', $application->candidate_profile_id)
                    ->value('users.preferred_locale') ?: 'fr';
                $candidateLocale = in_array($candidateLocale, ['fr', 'en', 'de', 'es'], true) ? $candidateLocale : 'fr';
                $notificationDetails = [
                    'candidate_profile_id' => $application->candidate_profile_id,
                    'company_name' => $companyName ?: 'Une entreprise',
                    'job_title' => $jobTitle ?: 'votre candidature',
                    'expires_at' => $expiresAt,
                    'locale' => $candidateLocale,
                ];
                DB::table('candidate_notifications')->insert([
                    'candidate_profile_id' => $application->candidate_profile_id,
                    'type' => 'original_cv_shared',
                    'title' => __('notifications.db_title', [], $candidateLocale),
                    'body' => __('notifications.db_body', ['company' => $companyName ?: 'Une entreprise'], $candidateLocale),
                    'data' => json_encode(['company_id' => $companyId, 'application_id' => $application->id, 'expires_at' => (string) $expiresAt], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            DB::table('audit_logs')->insert([
                'actor_user_id' => $recruiterId, 'company_id' => $companyId,
                'action' => 'recruiter.original_cv_access_granted',
                'subject_type' => 'application', 'subject_id' => $application->id,
                'metadata' => json_encode(['expires_at' => (string) $expiresAt, 'candidate_document_id' => $document->id], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return true;
        });

        if ($granted && $notificationDetails) {
            try {
                $candidate = CandidateProfile::with('user')->find($notificationDetails['candidate_profile_id']);
                if ($candidate?->user?->email) {
                    Notification::route('mail', $candidate->user->email)->notifyNow(
                        new OriginalCvSharedNotification(
                            $notificationDetails['company_name'],
                            $notificationDetails['job_title'],
                            $notificationDetails['expires_at'],
                            $notificationDetails['locale']
                        )
                    );
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $granted;
    }

    public function downloadOriginal(Application $application, int $companyId, int $actorId): StreamedResponse
    {
        $grant = DB::table('candidate_cv_access_grants')
            ->where('application_id', $application->id)->where('company_id', $companyId)
            ->where('candidate_profile_id', $application->candidate_profile_id)
            ->whereNotNull('candidate_document_id')
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();

        $consent = DB::table('privacy_consents')
            ->where('candidate_profile_id', $application->candidate_profile_id)
            ->where('purpose', self::PURPOSE)
            ->where('policy_version', PrivacyConsent::CV_SHARING_POLICY_VERSION)
            ->where('policy_text', PrivacyConsent::CV_SHARING_POLICY_TEXT)
            ->where('policy_hash', PrivacyConsent::currentPolicyHash())
            ->where('granted', true)->whereNull('withdrawn_at')->exists();

        abort_unless($grant && $consent && !$application->withdrawn_at && $application->status !== 'withdrawn', 403);

        $document = CandidateDocument::query()
            ->whereKey($grant->candidate_document_id)
            ->where('candidate_profile_id', $application->candidate_profile_id)
            ->where('document_type', 'cv')
            ->firstOrFail();

        $disk = $document->original_disk;
        abort_unless($disk === config('talentmatch.private_cv_disk', 'local'), 404);
        abort_unless($document->original_path, 404);
        app(PrivateLocalStorage::class)->assertFile($disk, $document->original_path, 404);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $actorId, 'company_id' => $companyId,
            'action' => 'recruiter.original_cv_downloaded',
            'subject_type' => 'candidate_document', 'subject_id' => $document->id,
            'metadata' => json_encode(['application_id' => $application->id], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return Storage::disk($disk)->download($document->original_path, 'CV-original-' . $application->candidate_profile_id . '.' . pathinfo($document->original_filename ?? 'cv.pdf', PATHINFO_EXTENSION));
    }

    public function revokeApplicationGrant(int $applicationId, int $actorId): void
    {
        DB::table('candidate_cv_access_grants')->where('application_id', $applicationId)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $actorId,
            'action' => 'candidate.application_cv_access_revoked',
            'subject_type' => 'application',
            'subject_id' => $applicationId,
            'created_at' => now(),
        ]);
    }

    public function withdrawConsent(int $profileId, int $actorId): void
    {
        DB::transaction(function () use ($profileId, $actorId) {
            DB::table('privacy_consents')->where('candidate_profile_id', $profileId)
                ->where('purpose', self::PURPOSE)->where('granted', true)
                ->whereNull('withdrawn_at')->update(['granted' => false, 'withdrawn_at' => now(), 'updated_at' => now()]);

            DB::table('candidate_cv_access_grants')->where('candidate_profile_id', $profileId)
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $actorId, 'action' => 'candidate.original_cv_sharing_consent_withdrawn',
                'subject_type' => 'candidate_profile', 'subject_id' => $profileId,
                'created_at' => now(),
            ]);
        });
    }
}
