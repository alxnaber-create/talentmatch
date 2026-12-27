<?php

namespace App\\Http\\Controllers;

use App\\Models\\PrivacyConsent;
use App\\Services\\CvSharingService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;

class CandidatePrivacyController extends Controller
{
    public function grantOriginalCvSharing(Request $request): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        $request->validate(['cv_sharing_consent' => ['required', 'accepted']]);
        $profile = $request->user()->candidateProfile()->firstOrFail();

        if (!PrivacyConsent::hasCurrentGrant($profile->id)) {
            PrivacyConsent::create([
                'candidate_profile_id' => $profile->id,
                'purpose' => 'original_cv_sharing_after_recruiter_interest',
                'policy_version' => PrivacyConsent::CV_SHARING_POLICY_VERSION,
                'policy_text' => PrivacyConsent::CV_SHARING_POLICY_TEXT,
                'policy_hash' => PrivacyConsent::currentPolicyHash(),
                'capture_ip_hash' => $request->ip()
                    ? hash_hmac('sha256', $request->ip(), (string) config('app.key'))
                    : null,
                'granted' => true,
                'granted_at' => now(),
                'capture_method' => 'web',
            ]);
        }

        return redirect()->route('candidate.dashboard')->with('status', 'Votre autorisation de partage du CV original est enregistrée.');
    }

    public function withdrawOriginalCvSharing(Request $request, CvSharingService $sharing): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        $profile = $request->user()->candidateProfile()->firstOrFail();
        $sharing->withdrawConsent($profile->id, $request->user()->id);

        return back()->with('status', 'Votre autorisation de partage du CV original est retirée. Les accès actifs dans Linktence ont été révoqués. Les copies déjà téléchargées ne peuvent pas être récupérées.');
    }
}
