<?php

namespace Tests\Feature;

use App\Models\CandidateDocument;
use App\Models\CandidateIdentity;
use App\Models\CandidateProfile;
use App\Models\User;
use App\Services\CvProcessing\CvIdentityRiskAnalyzer;
use App\Services\CvProcessing\DocxAnonymizedDraftGenerator;
use App\Services\CvProcessing\LocalCvTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class AdminCvReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        config(['talentmatch.admin_emails' => ['admin@example.test']]);

        return User::create([
            'name' => 'TalentMatch Admin',
            'email' => 'admin@example.test',
            'password' => 'password',
            'account_type' => 'admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function candidateDocument(): CandidateDocument
    {
        $user = User::create([
            'name' => 'Candidate',
            'email' => 'candidate-review@example.test',
            'password' => 'password',
            'account_type' => 'candidate',
            'status' => 'active',
        ]);

        $profile = CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => 'FR123456',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        CandidateIdentity::create([
            'candidate_profile_id' => $profile->id,
            'first_name_encrypted' => encrypt('Jean'),
            'last_name_encrypted' => encrypt('Dupont'),
            'email_encrypted' => encrypt('candidate-review@example.test'),
        ]);

        Storage::disk('local')->put('candidate-cvs/' . $profile->id . '/original.docx', 'private original');

        return CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'local',
            'original_path' => 'candidate-cvs/' . $profile->id . '/original.docx',
            'original_filename' => 'original.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 16,
            'sha256' => hash('sha256', 'private original'),
            'processing_status' => 'review_required',
        ]);
    }

    public function test_non_admin_cannot_access_cv_review(): void
    {
        config(['talentmatch.admin_emails' => ['admin@example.test']]);
        $user = User::create([
            'name' => 'Recruiter',
            'email' => 'recruiter-review@example.test',
            'password' => 'password',
            'account_type' => 'recruiter',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('admin.cv-reviews.index'))
            ->assertForbidden();
    }

    public function test_draft_generation_never_automatically_approves_or_publishes_cv(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $document = $this->candidateDocument();

        $extractor = Mockery::mock(LocalCvTextExtractor::class);
        $extractor->shouldReceive('extract')->once()->with(Mockery::on(fn ($value) => $value->id === $document->id))
            ->andReturn(['status' => 'extracted_for_review', 'text' => str_repeat('Professional experience and skills. ', 8)]);
        $analyzer = Mockery::mock(CvIdentityRiskAnalyzer::class);
        $analyzer->shouldReceive('analyze')->once()->andReturn([
            'status' => 'blocked',
            'flags' => ['email_pattern'],
            'automated_clearance' => false,
            'recruiter_accessible' => false,
        ]);
        $generator = Mockery::mock(DocxAnonymizedDraftGenerator::class);
        $generator->shouldReceive('generate')->once()->andReturn([
            'status' => 'manual_review_required',
            'disk' => 'local',
            'path' => 'candidate-cvs/' . $document->candidate_profile_id . '/anonymized-drafts/draft.docx',
            'sha256' => hash('sha256', 'draft'),
            'warning' => 'Manual review required.',
            'recruiter_accessible' => false,
        ]);

        Storage::disk('local')->put(
            'candidate-cvs/' . $document->candidate_profile_id . '/anonymized-drafts/draft.docx',
            'draft'
        );

        $this->instance(LocalCvTextExtractor::class, $extractor);
        $this->instance(CvIdentityRiskAnalyzer::class, $analyzer);
        $this->instance(DocxAnonymizedDraftGenerator::class, $generator);

        $this->actingAs($admin)
            ->post(route('admin.cv-reviews.prepare', $document->id))
            ->assertRedirect();

        $document->refresh();
        $this->assertSame('draft_ready', $document->processing_status);
        $this->assertFalse($document->processing_metadata['automated_clearance']);
        $this->assertFalse($document->processing_metadata['recruiter_accessible']);
        $this->assertSame(['email_pattern'], $document->processing_metadata['risk_flags']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'candidate.cv_anonymized_draft_generated',
            'subject_id' => $document->id,
        ]);
    }

    public function test_admin_cannot_approve_without_an_existing_private_anonymized_draft(): void
    {
        $admin = $this->admin();
        $document = $this->candidateDocument();

        $this->actingAs($admin)
            ->post(route('admin.cv-reviews.decide', $document->id), [
                'decision' => 'approved',
                'reason' => 'Contrôle manuel effectué et validé.',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('candidate_documents', [
            'id' => $document->id,
            'processing_status' => 'review_required',
        ]);
    }

    public function test_admin_approval_keeps_cv_private_and_requires_a_reason(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $document = $this->candidateDocument();
        $draftPath = 'candidate-cvs/' . $document->candidate_profile_id . '/anonymized-drafts/approved.docx';
        Storage::disk('local')->put($draftPath, 'reviewed draft');
        Storage::disk('local')->setVisibility($draftPath, 'private');
        $document->anonymized_disk = 'local';
        $document->anonymized_path = $draftPath;
        $document->processing_metadata = [
            'automated_clearance' => false,
            'recruiter_accessible' => false,
        ];
        $document->save();

        $this->actingAs($admin)
            ->post(route('admin.cv-reviews.decide', $document->id), [
                'decision' => 'approved',
                'reason' => 'Contrôle manuel du document terminé.',
            ])
            ->assertRedirect(route('admin.cv-reviews.show', $document->id));

        $document->refresh();
        $this->assertSame('approved', $document->processing_status);
        $this->assertFalse($document->processing_metadata['recruiter_accessible']);
        Storage::disk('local')->assertExists($draftPath);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'candidate.cv_review_decided',
            'subject_id' => $document->id,
        ]);
    }
}
