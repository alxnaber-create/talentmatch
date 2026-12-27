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
        $quizQuestions = $this->quizForView($assessment);
        return view('candidate.assessments.language', compact('assessment', 'quizQuestions'));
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
        app(\App\Services\PrivateLocalStorage::class)->assertDisk($disk, 422);
        $assessment = CandidateLanguageAssessment::firstOrCreate(
            ['candidate_profile_id' => $profile->id],
            ['native_language' => $profile->native_language, 'audio_paths' => [], 'status' => 'in_progress']
        );
        $paths = $assessment->audio_paths ?? [];
        foreach (self::SLOTS as $slot) {
            if ($request->hasFile($slot)) {
                $previousPath = $paths[$slot] ?? null;
                $storedPath = $request->file($slot)->store("candidate-assessments/{$profile->id}/{$slot}", $disk);

                // Keep the previous recording until the replacement has been
                // stored successfully; a failed write must not erase a valid
                // candidate submission.
                if ($storedPath) {
                    $absolutePath = Storage::disk($disk)->path($storedPath);
                    @chmod(dirname($absolutePath), 0700);
                    @chmod($absolutePath, 0600);
                    app(\\App\\Services\\PrivateLocalStorage::class)->assertFile($disk, $storedPath, 500);
                    $paths[$slot] = $storedPath;

                    if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $storedPath) {
                        Storage::disk($disk)->delete($previousPath);
                    }
                }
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
    public function startQuiz(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        abort_unless(in_array($profile->native_language, ['fr', 'de', 'es'], true), 422);
        $assessment = CandidateLanguageAssessment::firstOrCreate(
            ['candidate_profile_id' => $profile->id],
            ['native_language' => $profile->native_language, 'audio_paths' => [], 'status' => 'in_progress']
        );
        abort_if($assessment->status === 'completed', 422, 'Ce quiz a déjà été terminé.');
        $bank = config('language_quiz.questions');
        $assessment->update([
            'native_language' => $profile->native_language,
            'quiz_questions' => [
                'en' => array_column($bank['en'], 'id'),
                'native' => array_column($bank[$profile->native_language], 'id'),
            ],
            'quiz_answers' => null,
            'quiz_started_at' => now(),
            'quiz_completed_at' => null,
            'quiz_score' => null,
            'english_level' => null,
            'native_level' => null,
            'status' => 'quiz_in_progress',
        ]);
        return redirect()->route('candidate.assessments.language');
    }

    public function submitQuiz(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);
        $assessment = CandidateLanguageAssessment::where('candidate_profile_id', $profile->id)->firstOrFail();
        abort_unless($assessment->quiz_started_at && !$assessment->quiz_completed_at, 422, 'Aucun quiz actif.');
        $duration = (int) config('language_quiz.duration_minutes', 15);
        if ($assessment->quiz_started_at->diffInSeconds(now()) > ($duration * 60)) {
            $assessment->update(['quiz_completed_at' => now(), 'status' => 'quiz_expired']);
            return redirect()->route('candidate.assessments.language')->withErrors(['quiz' => 'Le temps imparti est écoulé. Vous pouvez recommencer.']);
        }

        $validated = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'in:a,b,c']]);
        $bank = config('language_quiz.questions');
        $questionIds = $assessment->quiz_questions ?? [];
        $scores = [];
        foreach (['en' => 'en', 'native' => $assessment->native_language] as $group => $language) {
            $correct = 0;
            $total = 0;
            foreach (($questionIds[$group] ?? []) as $id) {
                $question = collect($bank[$language] ?? [])->firstWhere('id', $id);
                if (!$question) continue;
                $total++;
                $answer = $validated['answers'][$id] ?? null;
                if ($answer && hash_equals($question['answer'], $answer)) $correct++;
            }
            $scores[$group] = $total ? (int) round(($correct / $total) * 100) : 0;
        }
        $overall = (int) round(($scores['en'] + $scores['native']) / 2);
        $level = fn (int $score) => $score >= 75 ? 'B2' : ($score >= 50 ? 'B1' : ($score >= 25 ? 'A2' : 'A1'));
        $assessment->update([
            'quiz_answers' => $validated['answers'] ?? [],
            'quiz_completed_at' => now(),
            'quiz_score' => $overall,
            'english_level' => $level($scores['en']),
            'native_level' => $level($scores['native']),
            'status' => 'completed',
        ]);
        return redirect()->route('candidate.assessments.language')->with('status', 'Quiz terminé. Les résultats sont indicatifs et doivent être interprétés avec les enregistrements et une revue humaine.');
    }

    private function quizForView(CandidateLanguageAssessment $assessment): array
    {
        if (!$assessment->quiz_started_at || $assessment->quiz_completed_at) return [];
        $bank = config('language_quiz.questions');
        $result = [];
        foreach (['en' => 'en', 'native' => $assessment->native_language] as $group => $language) {
            foreach (($assessment->quiz_questions[$group] ?? []) as $id) {
                $question = collect($bank[$language] ?? [])->firstWhere('id', $id);
                if ($question) {
                    unset($question['answer']);
                    $question['group'] = $group;
                    $result[] = $question;
                }
            }
        }
        return $result;
    }

}
