<?php

namespace App\Http\Controllers;

use App\Models\CandidateDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CandidateDocumentController extends Controller
{
    private function profile(Request $request)
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        return $request->user()->candidateProfile()->firstOrFail();
    }

    public function index(Request $request): View
    {
        $profile = $this->profile($request);
        $documents = CandidateDocument::where('candidate_profile_id', $profile->id)
            ->where('document_type', 'cv')->latest()->get();

        return view('candidate.documents.index', compact('profile', 'documents'));
    }

    public function store(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate([
            'cv' => ['required', 'file', 'mimes:pdf,docx', 'max:5120'],
        ]);

        $file = $data['cv'];
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension, ['pdf', 'docx'], true), 422, 'Format de fichier non autorisé.');

        $disk = config('talentmatch.private_cv_disk', 'local');
        abort_if($disk === 'public' || config("filesystems.disks.{$disk}.visibility") === 'public', 500, 'Le stockage des CV doit être strictement privé.');
        abort_unless(config("filesystems.disks.{$disk}.driver") === 'local', 500, 'Le stockage des CV doit utiliser un disque privé local.');

        $path = $file->storeAs(
            'candidate-cvs/' . $profile->id,
            Str::uuid()->toString() . '.' . $extension,
            $disk
        );

        if (!$path) {
            return back()->withErrors(['cv' => 'Le stockage privé est indisponible. Réessayez plus tard.']);
        }

        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => $disk,
            'original_path' => $path,
            'original_filename' => Str::limit(basename($file->getClientOriginalName()), 180, ''),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'processing_status' => 'review_required',
        ]);

        DB::table('candidate_cv_access_grants')
            ->where('candidate_profile_id', $profile->id)
            ->where(function ($query) use ($document) {
                $query->whereNull('candidate_document_id')
                    ->orWhere('candidate_document_id', '!=', $document->id);
            })
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id,
            'action' => 'candidate.cv_uploaded',
            'subject_type' => 'candidate_document',
            'subject_id' => $document->id,
            'metadata' => json_encode(['document_type' => 'cv', 'size_bytes' => $file->getSize()]),
            'created_at' => now(),
        ]);

        return redirect()->route('candidate.documents.index')
            ->with('status', 'CV reçu et stocké dans un espace privé. Il reste en attente de contrôle et n’est pas visible des recruteurs.');
    }

    public function download(Request $request, int $document): StreamedResponse
    {
        $profile = $this->profile($request);
        $item = CandidateDocument::where('candidate_profile_id', $profile->id)
            ->where('document_type', 'cv')->findOrFail($document);

        $privateDisk = config('talentmatch.private_cv_disk', 'local');
        abort_unless(
            $privateDisk !== 'public'
            && $item->original_disk === $privateDisk
            && config("filesystems.disks.{$privateDisk}.driver") === 'local'
            && config("filesystems.disks.{$privateDisk}.visibility") !== 'public',
            404
        );
        abort_unless(Storage::disk($privateDisk)->exists($item->original_path), 404);
        abort_unless(Storage::disk($privateDisk)->getVisibility($item->original_path) !== 'public', 404);

        return Storage::disk($privateDisk)->download(
            $item->original_path,
            $item->original_filename ?: 'mon-cv'
        );
    }

    public function destroy(Request $request, int $document): RedirectResponse
    {
        $profile = $this->profile($request);
        $item = CandidateDocument::where('candidate_profile_id', $profile->id)
            ->where('document_type', 'cv')->findOrFail($document);

        $disk = Storage::disk($item->original_disk);
        if ($disk->exists($item->original_path) && !$disk->delete($item->original_path)) {
            return back()->withErrors(['cv' => 'La suppression du fichier a échoué. Réessayez plus tard.']);
        }

        DB::transaction(function () use ($request, $item) {
            DB::table('candidate_cv_access_grants')
                ->where('candidate_document_id', $item->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => 'candidate.cv_deleted',
                'subject_type' => 'candidate_document',
                'subject_id' => $item->id,
                'metadata' => json_encode(['document_type' => 'cv']),
                'created_at' => now(),
            ]);

            $item->delete();
        });

        return back()->with('status', 'Le CV a été supprimé de votre espace TalentMatch.');
    }
}
