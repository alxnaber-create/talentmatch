<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\JobOffer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CandidateOfferController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        $offers = JobOffer::with('company:id,name,country_code')
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('published_at')
            ->paginate(15);
        return view('candidate.offers.index', compact('offers'));
    }

    public function show(Request $request, int $offer): View
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        $jobOffer = JobOffer::with('company:id,name,country_code')
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->findOrFail($offer);
        $profile = $request->user()->candidateProfile;
        $hasApplied = $profile ? Application::where('job_offer_id', $jobOffer->id)->where('candidate_profile_id', $profile->id)->exists() : false;
        return view('candidate.offers.show', ['offer' => $jobOffer, 'hasApplied' => $hasApplied]);
    }
}
