<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\CvSharingService;
use App\Services\Matching\DeterministicMatchingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class RecruiterApplicationController extends Controller
{
    private function companyFor(Request $request)
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $memberships = $request->user()->companyMemberships()->with('company')
            ->where('status', 'active')
            ->whereHas('company', fn ($q) => $q->where('status', 'verified'))
            ->get();

        // Never silently select a tenant when the recruiter belongs to several companies.
        abort_unless($memberships->count() === 1, 403, 'Un seul rattachement à une entreprise vérifiée est requis pour accéder à cet espace.');
        return $memberships->first()->company;
    }

    public function index(Request $request): View
    {
        $company = $this->companyFor($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:submitted,under_review,shortlisted,rejected,hired'],
            'offer' => ['nullable', 'integer'],
            'assessment' => ['nullable', 'in:audio_pending,audio_submitted,quiz_pending,quiz_completed,review_pending,review_completed'],
        ]);

        $offers = \App\Models\JobOffer::where('company_id', $company->id)->orderBy('title')->get(['id', 'title']);
        $query = Application::with([
                'jobOffer', 'candidateProfile',
                'cvPublications' => fn ($query) => $query->where('company_id', $company->id)->whereNull('revoked_at'),
            ])
            ->whereHas('jobOffer', fn ($q) => $q->where('company_id', $company->id))
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn');

        if (!empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->whereHas('candidateProfile', fn ($q) => $q->where('public_id', 'like', '%' . $term . '%'));
        }
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['offer'])) {
            $query->where('job_offer_id', $filters['offer']);
        }
        if (!empty($filters['assessment'])) {
            $mode = $filters['assessment'];
            $query->whereHas('candidateProfile.languageAssessment', function ($q) use ($mode, $company) {
                if ($mode === 'audio_pending') $q->whereNull('audio_submitted_at');
                if ($mode === 'audio_submitted') $q->whereNotNull('audio_submitted_at');
                if ($mode === 'quiz_pending') $q->whereNull('quiz_completed_at');
                if ($mode === 'quiz_completed') $q->whereNotNull('quiz_completed_at');
                if ($mode === 'review_pending') $q->whereNotExists(function ($sub) use ($company) {
                    $sub->select(DB::raw(1))->from('application_language_reviews')
                        ->whereColumn('application_language_reviews.application_id', 'applications.id')
                        ->where('application_language_reviews.company_id', $company->id);
                });
                if ($mode === 'review_completed') $q->whereExists(function ($sub) use ($company) {
                    $sub->select(DB::raw(1))->from('application_language_reviews')
                        ->whereColumn('application_language_reviews.application_id', 'applications.id')
                        ->where('application_language_reviews.company_id', $company->id);
                });
            });
            if (in_array($mode, ['review_pending', 'review_completed'], true)) {
                $query->whereHas('candidateProfile.languageAssessment');
            }
        }

        $applications = $query->latest('submitted_at')->paginate(25)->withQueryString();
        return view('recruiter.applications.index', compact('company', 'applications', 'offers', 'filters'));
    }

    public function scorecard(Request $request, int $application, DeterministicMatchingService $matching): View
    {
        $company = $this->companyFor($request);
        $item = Application::query()
            ->whereKey($application)
            ->whereNotNull('candidate_profile_id')
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($query) => $query->where('company_id', $company->id))
            ->firstOrFail();

        $scorecard = $matching->calculate($item);
        $assessment = \App\Models\CandidateLanguageAssessment::where('candidate_profile_id', $item->candidate_profile_id)->first();
        $languageReview = \App\Models\ApplicationLanguageReview::where('application_id', $item->id)->where('company_id', $company->id)->first();
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'company_id' => $company->id,
            'action' => 'application.scorecard_viewed',
            'subject_type' => 'application',
            'subject_id' => $item->id,
            'created_at' => now(),
        ]);

        return view('recruiter.applications.scorecard', compact('company', 'item', 'scorecard', 'assessment', 'languageReview'));
    }

    public function downloadApprovedCv(Request $request, int $application): StreamedResponse
    {
        $company = $this->companyFor($request);

        $item = Application::query()
            ->whereKey($application)
            ->whereNotNull('candidate_profile_id')
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($query) => $query->where('company_id', $company->id))
            ->firstOrFail();

        $publication = \App\Models\CandidateCvPublication::query()
            ->where('application_id', $item->id)
            ->where('company_id', $company->id)
            ->whereNull('revoked_at')
            ->whereHas('document', fn ($query) => $query
                ->where('candidate_profile_id', $item->candidate_profile_id)
                ->where('document_type', 'cv')
                ->where('processing_status', 'approved')
                ->whereNotNull('anonymized_disk')
                ->whereNotNull('anonymized_path'))
            ->with('document')
            ->latest('published_at')
            ->first();

        $document = $publication?->document;

        abort_unless($document, 404);
        $privateDisk = config('talentmatch.private_cv_disk', 'local');
        abort_unless($document->anonymized_disk === $privateDisk, 404);
        app(\App\Services\PrivateLocalStorage::class)->assertFile($privateDisk, $document->anonymized_path, 404);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'company_id' => $company->id,
            'action' => 'recruiter.approved_anonymized_cv_downloaded',
            'subject_type' => 'candidate_document',
            'subject_id' => $document->id,
            'metadata' => json_encode(['application_id' => $item->id], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return Storage::disk($document->anonymized_disk)->download(
            $document->anonymized_path,
            'CV-anonymise-' . $item->candidate_profile_id . '.docx'
        );
    }

    public function registerInterest(Request $request, int $application, CvSharingService $sharing): RedirectResponse
    {
        $company = $this->companyFor($request);
        $item = Application::query()
            ->whereNotNull('candidate_profile_id')
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($q) => $q->where('company_id', $company->id))
            ->findOrFail($application);
        $granted = $sharing->registerInterest($item, $company->id, $request->user()->id);
        return back()->with('status', $granted
            ? 'Intérêt enregistré. Le CV original est accessible temporairement selon votre autorisation.'
            : 'Intérêt enregistré. Aucun accès au CV original : le candidat n’a pas donné ou a retiré son autorisation.');
    }

    public function downloadOriginalCv(Request $request, int $application, CvSharingService $sharing): StreamedResponse
    {
        $company = $this->companyFor($request);
        $item = Application::query()
            ->whereNotNull('candidate_profile_id')
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($q) => $q->where('company_id', $company->id))
            ->findOrFail($application);
        return $sharing->downloadOriginal($item, $company->id, $request->user()->id);
    }

    public function assessmentAudio(Request $request, int $application, string $slot)
    {
        $company = $this->companyFor($request);
        abort_unless(in_array($slot, ['english_intro','english_scenario','english_argument','native_intro','native_scenario','native_argument'], true), 404);
        $item = Application::query()->whereKey($application)->whereNotNull('candidate_profile_id')->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($query) => $query->where('company_id', $company->id))
            ->firstOrFail();
        $assessment = \App\Models\CandidateLanguageAssessment::where('candidate_profile_id', $item->candidate_profile_id)->firstOrFail();
        $path = ($assessment->audio_paths ?? [])[$slot] ?? null;
        abort_unless($path, 404);
        $disk = config('talentmatch.private_cv_disk', 'local');
        app(\App\Services\PrivateLocalStorage::class)->assertFile($disk, $path, 404);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $company->id,
            'action' => 'recruiter.language_assessment_audio_viewed',
            'subject_type' => 'application', 'subject_id' => $item->id,
            'metadata' => json_encode(['slot' => $slot], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        $response = response()->file(Storage::disk($disk)->path($path), [
            'Content-Type' => Storage::disk($disk)->mimeType($path) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        return $response;
    }

    public function saveLanguageReview(Request $request, int $application): RedirectResponse
    {
        $company = $this->companyFor($request);
        $item = Application::query()
            ->whereKey($application)->whereNotNull('candidate_profile_id')->whereNull('withdrawn_at')->where('status', '!=', 'withdrawn')
            ->whereHas('jobOffer', fn ($query) => $query->where('company_id', $company->id))
            ->firstOrFail();

        $data = $request->validate([
            'fluency_score' => ['required', 'integer', 'between:1,5'],
            'pronunciation_score' => ['required', 'integer', 'between:1,5'],
            'vocabulary_score' => ['required', 'integer', 'between:1,5'],
            'grammar_score' => ['required', 'integer', 'between:1,5'],
            'comprehension_score' => ['required', 'integer', 'between:1,5'],
            'english_level' => ['nullable', 'in:A1,A2,B1,B2,C1,C2'],
            'native_level' => ['nullable', 'in:A1,A2,B1,B2,C1,C2'],
            'evidence_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $review = \App\Models\ApplicationLanguageReview::updateOrCreate(
            ['application_id' => $item->id, 'company_id' => $company->id],
            [...$data, 'reviewed_by_user_id' => $request->user()->id, 'reviewed_at' => now()]
        );

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $company->id,
            'action' => 'application.language_review_saved', 'subject_type' => 'application',
            'subject_id' => $item->id,
            'metadata' => json_encode(['review_id' => $review->id], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return redirect()->route('recruiter.applications.scorecard', $item->id)
            ->with('status', 'Évaluation orale enregistrée.');
    }

    public function updateStatus(Request $request, int $application): RedirectResponse
    {
        $company = $this->companyFor($request);
        $data = $request->validate([
            'status' => ['required', 'in:under_review,shortlisted,rejected,hired'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $company, $application, $data) {
            $item = Application::whereNotNull('candidate_profile_id')
                ->whereNull('withdrawn_at')
                ->where('status', '!=', 'withdrawn')
                ->whereHas('jobOffer', fn ($q) => $q->where('company_id', $company->id))
                ->lockForUpdate()->findOrFail($application);
            abort_unless(in_array($item->status, ['submitted', 'under_review', 'shortlisted'], true), 422, 'Cette candidature ne peut plus être modifiée.');
            $from = $item->status;
            $item->update(['status' => $data['status']]);
            DB::table('application_events')->insert([
                'application_id' => $item->id,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'application.status_changed',
                'from_status' => $from,
                'to_status' => $data['status'],
                'note' => $data['note'] ?? null,
                'created_at' => now(),
            ]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $company->id,
                'action' => 'application.status_changed',
                'subject_type' => 'application',
                'subject_id' => $item->id,
                'metadata' => json_encode(['from' => $from, 'to' => $data['status']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
        return back()->with('status', 'Statut de la candidature mis à jour.');
    }
}
