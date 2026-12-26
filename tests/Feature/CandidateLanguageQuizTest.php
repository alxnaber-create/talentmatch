<?php

namespace Tests\Feature;

use App\Models\CandidateLanguageAssessment;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CandidateLanguageQuizTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(string $language = 'fr'): array
    {
        $user = User::create([
            'name' => 'Candidate', 'email' => uniqid('quiz-').'@example.test',
            'password' => 'password', 'account_type' => 'candidate',
            'email_verified_at' => now(),
        ]);
        $profile = CandidateProfile::create([
            'user_id' => $user->id, 'public_id' => strtoupper($language).'123456',
            'native_language' => $language, 'visibility' => 'private',
        ]);
        return [$user, $profile];
    }

    public function test_candidate_can_start_a_timed_quiz_and_submit_answers(): void
    {
        [$user, $profile] = $this->candidate('fr');

        $this->actingAs($user)->post(route('candidate.assessments.quiz.start'))->assertRedirect(route('candidate.assessments.language'));
        $assessment = CandidateLanguageAssessment::where('candidate_profile_id', $profile->id)->firstOrFail();
        $this->assertNotNull($assessment->quiz_started_at);
        $this->assertSame(4, count($assessment->quiz_questions['en']));
        $this->assertSame(4, count($assessment->quiz_questions['native']));

        $answers = [];
        foreach (['en', 'fr'] as $language) {
            foreach (config("language_quiz.questions.{$language}") as $question) {
                $answers[$question['id']] = $question['answer'];
            }
        }

        $this->actingAs($user)->post(route('candidate.assessments.quiz.submit'), ['answers' => $answers])
            ->assertRedirect(route('candidate.assessments.language'));
        $assessment->refresh();
        $this->assertSame(100, $assessment->quiz_score);
        $this->assertSame('B2', $assessment->english_level);
        $this->assertSame('B2', $assessment->native_level);
        $this->assertSame('completed', $assessment->status);
    }

    public function test_quiz_is_not_available_to_recruiter_accounts(): void
    {
        $user = User::create(['name' => 'Recruiter', 'email' => 'quiz-recruiter@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'email_verified_at' => now()]);
        $this->actingAs($user)->post(route('candidate.assessments.quiz.start'))->assertForbidden();
    }

    public function test_expired_quiz_is_not_scored(): void
    {
        [$user, $profile] = $this->candidate('es');
        $this->actingAs($user)->post(route('candidate.assessments.quiz.start'));
        $assessment = CandidateLanguageAssessment::where('candidate_profile_id', $profile->id)->firstOrFail();
        $assessment->update(['quiz_started_at' => now()->subMinutes(20)]);

        $this->actingAs($user)->post(route('candidate.assessments.quiz.submit'), ['answers' => []])
            ->assertRedirect(route('candidate.assessments.language'));
        $assessment->refresh();
        $this->assertSame('quiz_expired', $assessment->status);
        $this->assertNull($assessment->quiz_score);
    }
}
