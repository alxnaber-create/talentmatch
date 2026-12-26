<?php

namespace App\\Http\\Controllers;

use App\\Models\\CandidateDocument;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\View\\View;
use Symfony\\Component\\HttpFoundation\\StreamedResponse;

class AdminCvReviewController extends Controller
{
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

        return view('admin.cv-review-show', compact('item'));
    }

    public function downloadDraft(int $document): StreamedResponse
    {
        $item = CandidateDocument::findOrFail($document);
        abort_unless($item->document_type === 'cv' && $item->anonymized_disk && $item->anonymized_path, 404);
        abort_unless(Storage::disk($item->anonymized_disk)->exists($item->anonymized_path), 404);

        return Storage::disk($item->anonymized_disk)->download(
            $item->anonymized_path,
            'cv-anonymise-brouillon-' . $item->id . '.docx'
        );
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
                abort_unless(Storage::disk($item->anonymized_disk)->exists($item->anonymized_path), 422, 'Le brouillon est introuvable.');
                abort_if(Storage::disk($item->anonymized_disk)->getVisibility($item->anonymized_path) === 'public', 422, 'Le brouillon ne peut pas être public.');
            }

            $previous = $item->processing_status;
            $item->processing_status = $data['decision'];
            $item->save();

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
