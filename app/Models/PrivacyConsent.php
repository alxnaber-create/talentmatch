<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class PrivacyConsent extends Model
{
    // Bump the version whenever the user-facing consent wording changes.
    public const CV_SHARING_POLICY_VERSION = '2.1';
    public const CV_SHARING_POLICY_TEXT = 'J’autorise Linktence à partager mon CV original avec l’entreprise auprès de laquelle j’ai déposé une candidature, uniquement lorsque cette entreprise clique sur « Ce profil m’intéresse ». Ce partage sert exclusivement à permettre à cette entreprise d’examiner ma candidature. L’accès est limité à cette entreprise et à la candidature concernée, pendant 7 jours à compter de son activation. Cette autorisation est facultative et distincte des conditions générales d’utilisation. Je peux la retirer à tout moment depuis mon espace candidat ; le retrait bloque les nouveaux accès et révoque les accès encore actifs dans Linktence. Les copies téléchargées par l’entreprise avant le retrait ou l’expiration ne peuvent toutefois pas être récupérées.';

    protected $fillable = [
        'candidate_profile_id', 'purpose', 'policy_version', 'policy_text',
        'policy_hash', 'capture_ip_hash', 'granted', 'granted_at',
        'withdrawn_at', 'capture_method',
    ];

    protected function casts(): array
    {
        return ['granted' => 'boolean', 'granted_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public static function currentPolicyHash(): string
    {
        return hash('sha256', self::CV_SHARING_POLICY_TEXT);
    }

    public static function hasCurrentGrant(int $candidateProfileId): bool
    {
        return self::query()
            ->where('candidate_profile_id', $candidateProfileId)
            ->where('purpose', 'original_cv_sharing_after_recruiter_interest')
            ->where('policy_version', self::CV_SHARING_POLICY_VERSION)
            ->where('policy_text', self::CV_SHARING_POLICY_TEXT)
            ->where('policy_hash', self::currentPolicyHash())
            ->where('granted', true)
            ->whereNull('withdrawn_at')
            ->exists();
    }

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
