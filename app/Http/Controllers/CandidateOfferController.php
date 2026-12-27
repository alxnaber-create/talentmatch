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
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'contract_type' => ['nullable', 'in:permanent,fixed_term,temporary,internship,freelance'],
            'workplace_type' => ['nullable', 'in:onsite,hybrid,remote'],
            'country' => ['nullable', 'string', 'size:2'],
        ]);

        $offersQuery = JobOffer::with('company:id,name,country_code')
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if (!empty($filters['q'])) {
            $term = trim($filters['q']);
            $offersQuery->where(function ($query) use ($term) {
                $query->where('title', 'like', '%' . $term . '%')
                    ->orWhere('description', 'like', '%' . $term . '%')
                    ->orWhere('city', 'like', '%' . $term . '%')
                    ->orWhereHas('company', fn ($company) => $company->where('name', 'like', '%' . $term . '%'));
            });
        }
        if (!empty($filters['contract_type'])) {
            $offersQuery->where('contract_type', $filters['contract_type']);
        }
        if (!empty($filters['workplace_type'])) {
            $offersQuery->where('workplace_type', $filters['workplace_type']);
        }
        if (!empty($filters['country'])) {
            $offersQuery->where('country_code', strtoupper($filters['country']));
        }

        $offers = $offersQuery->latest('published_at')->paginate(15)->withQueryString();
        return view('candidate.offers.index', compact('offers', 'filters'));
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
