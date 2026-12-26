<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\JobOffer;
use App\Services\CvSharingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CandidateApplicationController extends Controller
{
    private function profile(Request $request)
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        return $request->user()->candidateProfile()->firstOrFail();
    }

    public function index(Request $request): View
    {
        $profile = $this->profile($request);
        $applications = Application::with(['jobOffer.company'])
            ->where('candidate_profile_id', $profile->id)
            ->latest('submitted_at')
            ->paginate(15);
        return view('candidate.applications.index', compact('applications'));
    }

    public function store(Request $request, int $offer): RedirectResponse
    {
        $profile = $this->profile($request);
        $job = JobOffer::where('status', 'published')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->findOrFail($offer);

        DB::transaction(function () use ($profile, $job, $request) {
            $application = Application::firstOrCreate(
                ['job_offer_id' => $job->id, 'candidate_profile_id' => $profile->id],
                ['status' => 'submitted', 'submitted_at' => now()]
            );
            abort_if(!$application->wasRecentlyCreated, 409, 'Vous avez déjà postulé à cette offre.');
            DB::table('application_events')->insert([
                'application_id' => $application->id,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'application.submitted',
                'to_status' => 'submitted',
                'metadata' => json_encode(['source' => 'candidate_portal'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => 'application.submitted',
                'subject_type' => 'application',
                'subject_id' => $application->id,
                'metadata' => json_encode(['job_offer_id' => $job->id], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('candidate.applications.index')->with('status', 'Votre candidature a été envoyée.');
    }

    public function withdraw(Request $request, int $application, CvSharingService $sharing): RedirectResponse
    {
        $profile = $this->profile($request);
        DB::transaction(function () use ($profile, $application, $request) {
            $item = Application::where('candidate_profile_id', $profile->id)->lockForUpdate()->findOrFail($application);
            abort_unless(in_array($item->status, ['submitted', 'under_review'], true), 422, 'Cette candidature ne peut plus être retirée.');
            $from = $item->status;
            $item->update(['status' => 'withdrawn', 'withdrawn_at' => now()]);
            DB::table('application_events')->insert([
                'application_id' => $item->id,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'application.withdrawn',
                'from_status' => $from,
                'to_status' => 'withdrawn',
                'created_at' => now(),
            ]);
        });
        $sharing->revokeApplicationGrant((int) $application, $request->user()->id);\n        DB::table('candidate_cv_publications')->where('application_id', $application)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        return back()->with('status', 'Votre candidature a été retirée. Les accès au CV original liés à cette candidature ont été révoqués.');
    }
}
