<?php

namespace App\Http\Controllers;

use App\Services\CvSharingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CandidatePrivacyController extends Controller
{
    public function withdrawOriginalCvSharing(Request $request, CvSharingService $sharing): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        $profile = $request->user()->candidateProfile()->firstOrFail();
        $sharing->withdrawConsent($profile->id, $request->user()->id);

        return back()->with('status', 'Votre autorisation de partage du CV original est retirée. Les accès actifs dans TalentMatch ont été révoqués. Les copies déjà téléchargées ne peuvent pas être récupérées.');
    }
}
