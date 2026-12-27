<?php

namespace App\Http\Controllers;

use App\Models\CandidateDocument;
use App\Models\Application;
use App\Services\CvProcessing\CvIdentityRiskAnalyzer;
use App\Services\CvProcessing\DocxAnonymizedDraftGenerator;
use App\Services\CvProcessing\LocalCvTextExtractor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminCvReviewController extends Controller
{
    private function assertPrivateDraftStorage(CandidateDocument $item): void
    {
        $disk = config('talentmatch.private_cv_disk', 'local');
        abort_unless(
            $disk !== 'public'
            && $item->anonymized_disk === $disk
            && config("filesystems.disks.{$disk}.driver") === 'local'
            && config("filesystems.disks.{$disk}.visibility") !== 'public',
            422,
            'Le brouillon doit rester sur le stockage local privé.'
        );
        abort_unless(Storage::disk($disk)->exists($item->anonymized_path), 422, 'Le brouillon anonymisé est introuvable.');
        abort_unless(Storage::disk($disk)->getVisibility($item->anonymized_path) !== 'public', 422, 'Le brouillon ne peut pas être public.');
    }

    public function index(): View
    {
        $documents = CandidateDocument::query()
            ->with('candidateProfile:id,public_id,native_language')
            ->where('document_type', 'cv')
            ->whereIn('processing_status', ['review_required', 'manual_review_required', 'blocked', 'draft_ready', 'approved'])
            ->latest()
            ->paginate(25);

        return view('admin.cv-reviews', compact('documents'));
    }

    public function show(int $document): View
    {
        $item = CandidateDocument::with('candidateProfile:id,public_id,native_language')->findOrFail($document);
        abort_unless($item->document_type === 'cv', 404);

        $applications = Application::with('jobOffer:id,company_id,title')
            ->where('candidate_profile_id', $item->candidate_profile_id)
            ->whereNull('withdrawn_at')
            ->where('status', '!=', 'withdrawn')
            ->latest('submitted_at')
            ->get();

        return view('admin.cv-review-show', compact('item', 'applications'));
    }

    public function prepareDraft(
        Request $request,
        int $document,
        LocalCvTextExtractor $extractor,
        CvIdentityRiskAnalyzer $analyzer,
        DocxAnonymizedDraftGenerator $generator
    ): RedirectResponse {
        $item = CandidateDocument::findOrFail($document);
        abort_unless($item->document_type === 'cv', 404);

        $extraction = $extractor->extract($item);
        if (($extraction['status'] ?? null) !== 'extracted_for_review' || empty($extraction['text'])) {
            $item->processing_status = 'review_required';
            $item->processing_error = $extraction['reason_code'] ?? 'extraction_not_available';
            $item->save();

            return back()->withErrors(['cv' => 'Extraction impossible ou incertaine. Le CV reste bloqué pour revue.']);
        }

        $risk = $analyzer->analyze($item, $extraction['text']);
        $draft = $generator->generate($item, $extraction['text']);

        if (empty($draft['path']) || empty($draft['disk'])) {
            $item->processing_status = 'review_required';
            $item->processing_error = $draft['reason_code'] ?? 'draft_not_generated';
            $item->save();

            return back()->withErrors(['cv' => 'Le brouillon n’a pas pu être généré. Le CV reste bloqué.']);
        }

        $item->anonymized_disk = $draft['disk'];
        $item->anonymized_path = $draft['path'];
        $item->processing_status = 'draft_ready';
        $item->processing_error = null;
        $item->processing_metadata = [
            'risk_flags' => $risk['flags'] ?? [],
            'risk_status' => $risk['status'] ?? 'unknown',
            'automated_clearance' => false,
            'recruiter_accessible' => false,
            'generator_warning' => $draft['warning'] ?? null,
            'draft_sha256' => $draft['sha256'] ?? null,
        ];
        $item->save();

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'action' => 'candidate.cv_anonymized_draft_generated',
            'subject_type' => 'candidate_document',
            'subject_id' => $item->id,
            'metadata' => json_encode([
                'risk_status' => $risk['status'] ?? 'unknown',
                'risk_flags' => $risk['flags'] ?? [],
                'draft_sha256' => $draft['sha256'] ?? null,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return back()->with('status', 'Brouillon privé généré. Il doit être téléchargé et contrôlé manuellement avant décision.');
    }

    public function downloadDraft(Request $request, int $document): StreamedResponse
    {
        $item = CandidateDocument::findOrFail($document);
        abort_unless($item->document_type === 'cv' && $item->anonymized_disk && $item->anonymized_path, 404);
        $this->assertPrivateDraftStorage($item);
        abort_unless(Storage::disk($item->anonymized_disk)->exists($item->anonymized_path), 404);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'action' => 'admin.candidate_cv_anonymized_draft_downloaded',
            'subject_type' => 'candidate_document',
            'subject_id' => $item->id,
            'metadata' => json_encode(['draft_sha256' => hash_file('sha256', Storage::disk($item->anonymized_disk)->path($item->anonymized_path))], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return Storage::disk($item->anonymized_disk)->download(
            $item->anonymized_path,
            'cv-anonymise-brouillon-' . $item->id . '.docx'
        );
    }

    public function publish(Request $request, int $document): RedirectResponse
    {
        $data = $request->validate([
            'application_id' => ['required', 'integer', 'exists:applications,id'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $document, $data) {
            $item = CandidateDocument::whereKey($document)->lockForUpdate()->firstOrFail();
            abort_unless($item->document_type === 'cv' && $item->processing_status === 'approved', 422, 'Le CV doit être approuvé avant publication.');
            abort_unless($item->anonymized_disk && $item->anonymized_path, 422, 'Le brouillon approuvé est introuvable.');
            $this->assertPrivateDraftStorage($item);
            abort_unless(Storage::disk($item->anonymized_disk)->exists($item->anonymized_path), 422, 'Le brouillon approuvé est introuvable.');

            $application = Application::with('jobOffer')->whereKey($data['application_id'])->lockForUpdate()->firstOrFail();
            abort_unless($application->candidate_profile_id === $item->candidate_profile_id, 422, 'Cette candidature ne correspond pas au candidat du CV.');
            abort_unless(! $application->withdrawn_at && $application->status !== 'withdrawn', 422, 'La candidature est retirée.');
            $companyId = $application->jobOffer->company_id;

            DB::table('candidate_cv_publications')->updateOrInsert(
                ['application_id' => $application->id, 'candidate_document_id' => $item->id],
                ['company_id' => $companyId, 'published_by_user_id' => $request->user()->id, 'published_at' => now(), 'revoked_at' => null, 'publication_reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now()]
            );
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id, 'company_id' => $companyId,
                'action' => 'candidate.anonymized_cv_published_to_application',
                'subject_type' => 'candidate_document', 'subject_id' => $item->id,
                'metadata' => json_encode(['application_id' => $application->id, 'reason' => $data['reason']], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'CV anonymisé publié uniquement pour cette candidature et cette entreprise.');
    }

    public function decide(Request $request, int $document): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,blocked'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $document, $data) {
            $item = CandidateDocument::whereKey($document)->lockForUpdate()->firstOrFail();
            abort_unless($item->document_type === 'cv', 404);

            if ($data['decision'] === 'approved') {
                abort_unless($item->anonymized_disk && $item->anonymized_path, 422, 'Aucun brouillon anonymisé n’est disponible.');
                $this->assertPrivateDraftStorage($item);
                abort_unless(Storage::disk($item->anonymized_disk)->exists($item->anonymized_path), 422, 'Le brouillon est introuvable.');
            }

            $previous = $item->processing_status;
            $item->processing_status = $data['decision'];
            $item->save();
            if ($data['decision'] === 'blocked') {
                DB::table('candidate_cv_publications')->where('candidate_document_id', $item->id)->whereNull('revoked_at')
                    ->update(['revoked_at' => now(), 'updated_at' => now()]);
            }

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => 'candidate.cv_review_decided',
                'subject_type' => 'candidate_document',
                'subject_id' => $item->id,
                'metadata' => json_encode([
                    'from' => $previous,
                    'decision' => $data['decision'],
                    'reason' => $data['reason'],
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.cv-reviews.show', $document)
            ->with('status', 'Décision enregistrée. Le document reste accessible uniquement aux administrateurs ; aucune publication recruteur n’est déclenchée.');
    }
}
