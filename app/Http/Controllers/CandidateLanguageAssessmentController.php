<?php

namespace App\Http\Controllers;

use App\Models\CandidateLanguageAssessment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CandidateLanguageAssessmentController extends Controller
{
    private const SLOTS = [
        'english_intro', 'english_scenario', 'english_argument',
        'native_intro', 'native_scenario', 'native_argument',
    ];

    private function profile(Request $request)
    {
        abort_unless($request->user()->account_type === 'candidate', 403);
        return $request->user()->candidateProfile()->firstOrFail();
    }

    public function show(Request $request): View
    {
        $profile = $this->profile($request);
        abort_unless(in_array($profile->native_language, ['fr', 'de', 'es'], true), 422, 'Définissez votre langue maternelle (fr, de ou es) avant de commencer.');
        $assessment = CandidateLanguageAssessment::firstOrCreate(
            ['candidate_profile_id' => $profile->id],
            ['native_language' => $profile->native_language, 'audio_paths' => [], 'status' => 'in_progress']
        );
        $quizQuestions = $this->quizForView($assessment);\n        return view('candidate.assessments.language', compact('assessment', 'quizQuestions'));
    }

    public function uploadAudio(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        abort_unless(in_array($profile->native_language, ['fr', 'de', 'es'], true), 422);
        $data = $request->validate([
            'english_intro' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
            'english_scenario' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
            'english_argument' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
            'native_intro' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
            'native_scenario' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
            'native_argument' => ['nullable', 'file', 'mimes:mp3,wav,m4a,webm,ogg', 'max:20480'],
        ]);
        $disk = config('talentmatch.private_cv_disk', 'local');
        abort_unless(config("filesystems.disks.{$disk}.driver") === 'local', 422, 'Le stockage audio doit être un disque local privé.');
        $assessment = CandidateLanguageAssessment::firstOrCreate(
            ['candidate_profile_id' => $profile->id],
            ['native_language' => $profile->native_language, 'audio_paths' => [], 'status' => 'in_progress']
        );
        $paths = $assessment->audio_paths ?? [];
        foreach (self::SLOTS as $slot) {
            if ($request->hasFile($slot)) {
                if (!empty($paths[$slot])) Storage::disk($disk)->delete($paths[$slot]);
                $paths[$slot] = $request->file($slot)->store("candidate-assessments/{$profile->id}/{$slot}", $disk);
            }
        }
        $complete = collect(self::SLOTS)->every(fn ($slot) => !empty($paths[$slot]));
        $assessment->update([
            'native_language' => $profile->native_language,
            'audio_paths' => $paths,
            'audio_submitted_at' => $complete ? now() : null,
            'status' => $complete ? 'audio_submitted' : 'in_progress',
        ]);
        return back()->with('status', $complete ? 'Les six enregistrements ont été transmis.' : 'Enregistrements sauvegardés. Vous pouvez compléter les autres plus tard.');
    }
}
