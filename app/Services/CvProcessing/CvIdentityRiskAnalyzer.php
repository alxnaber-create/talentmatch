<?php

namespace App\\Services\\CvProcessing;

use App\\Models\\CandidateDocument;

/**
 * Conservative identifier detector. A clean result is NOT proof of anonymity:
 * it only means this limited text scan found no configured direct identifiers.
 */
class CvIdentityRiskAnalyzer
{
    public function analyze(CandidateDocument $document, string $text): array
    {
        $profile = $document->candidateProfile()->with('identity')->first();
        if (!$profile || !$profile->identity) {
            return $this->blocked(['identity_record_missing']);
        }

        $identity = $profile->identity;
        $direct = [
            'first_name' => $this->decrypt($identity->first_name_encrypted),
            'last_name' => $this->decrypt($identity->last_name_encrypted),
            'email' => $this->decrypt($identity->email_encrypted),
            'phone' => $this->decrypt($identity->phone_encrypted),
            'address' => $this->decrypt($identity->address_encrypted),
        ];

        $flags = [];
        foreach ($direct as $kind => $value) {
            if (!$value || mb_strlen(trim($value)) < 3) {
                continue;
            }

            $needle = trim($value);
            if ($kind === 'phone') {
                $needle = preg_replace('/[^0-9+]/', '', $needle) ?? '';
                $haystack = preg_replace('/[^0-9+]/', '', $text) ?? '';
                if (strlen($needle) >= 7 && str_contains($haystack, $needle)) {
                    $flags[] = 'identity_' . $kind;
                }
            } elseif ($kind === 'address') {
                if (mb_strlen($needle) >= 6 && mb_stripos($text, $needle) !== false) {
                    $flags[] = 'identity_' . $kind;
                }
            } elseif (mb_stripos($text, $needle) !== false) {
                $flags[] = 'identity_' . $kind;
            }
        }

        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\\.[A-Z]{2,}/iu', $text)) {
            $flags[] = 'email_pattern';
        }
        if (preg_match('/(?:https?:\\/\\/|www\\.)[^\\s<>]+/iu', $text)) {
            $flags[] = 'url_pattern';
        }
        if (preg_match('/(?:\\+?\\d[\\d .()\\/-]{7,}\\d)/u', $text)) {
            $flags[] = 'phone_pattern';
        }

        $flags = array_values(array_unique($flags));
        if ($flags !== []) {
            return $this->blocked($flags);
        }

        return [
            'status' => 'manual_review_required',
            'flags' => [],
            'automated_clearance' => false,
            'recruiter_accessible' => false,
            'message' => 'Aucun identifiant direct détecté par les contrôles limités ; une revue humaine et un contrôle du fichier complet restent obligatoires.',
        ];
    }

    private function decrypt(?string $value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\\Throwable) {
            return null;
        }
    }

    private function blocked(array $flags): array
    {
        return [
            'status' => 'blocked',
            'flags' => $flags,
            'automated_clearance' => false,
            'recruiter_accessible' => false,
        ];
    }
}
