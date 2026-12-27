<?php

namespace Tests\Feature;

use App\Models\CandidateDocument;
use App\Models\CandidateProfile;
use App\Models\User;
use App\Services\CvProcessing\LocalCvTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class PrivateCvStorageTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(): array
    {
        $user = User::create([
            'name' => 'Candidate',
            'email' => 'private-cv@example.test',
            'password' => 'StrongPassword123',
            'account_type' => 'candidate',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $profile = CandidateProfile::create([
            'user_id' => $user->id,
            'public_id' => 'PRIV1234',
            'native_language' => 'fr',
            'visibility' => 'private',
        ]);

        return [$user, $profile];
    }

    public function test_candidate_cv_download_rejects_a_public_storage_disk(): void
    {
        Storage::fake('public');
        config(['talentmatch.private_cv_disk' => 'local']);

        [$user, $profile] = $this->candidate();
        $path = 'candidate-cvs/' . $profile->id . '/exposed.pdf';
        Storage::disk('public')->put($path, 'private candidate data');

        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'public',
            'original_path' => $path,
            'original_filename' => 'cv.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 22,
            'processing_status' => 'review_required',
        ]);

        $this->actingAs($user)
            ->get(route('candidate.documents.download', $document->id))
            ->assertNotFound();
    }

    public function test_cv_upload_rejects_a_public_disk_configuration(): void
    {
        Storage::fake('public');
        config(['talentmatch.private_cv_disk' => 'public']);
        [$user] = $this->candidate();

        $this->actingAs($user)
            ->post(route('candidate.documents.store'), [
                'cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
            ])
            ->assertStatus(500);

        $this->assertDatabaseCount('candidate_documents', 0);
    }

    public function test_candidate_cannot_delete_a_cv_from_a_public_storage_disk(): void
    {
        Storage::fake('public');
        config(['talentmatch.private_cv_disk' => 'local']);
        [$user, $profile] = $this->candidate();
        $path = 'candidate-cvs/' . $profile->id . '/exposed.pdf';
        Storage::disk('public')->put($path, 'must remain untouched');

        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'public',
            'original_path' => $path,
            'original_filename' => 'cv.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 20,
            'processing_status' => 'review_required',
        ]);

        $this->actingAs($user)
            ->delete(route('candidate.documents.destroy', $document->id))
            ->assertNotFound();

        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->assertDatabaseHas('candidate_documents', ['id' => $document->id]);
    }

    public function test_candidate_cv_deletion_removes_original_and_anonymized_files(): void
    {
        Storage::fake('local');
        config(['talentmatch.private_cv_disk' => 'local']);
        [$user, $profile] = $this->candidate();
        $original = 'candidate-cvs/' . $profile->id . '/original.pdf';
        $anonymized = 'candidate-cvs/' . $profile->id . '/anonymized.pdf';
        Storage::disk('local')->put($original, 'original candidate data');
        Storage::disk('local')->put($anonymized, 'anonymized candidate data');

        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'local',
            'original_path' => $original,
            'original_filename' => 'cv.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 23,
            'processing_status' => 'approved',
        ]);
        $document->forceFill([
            'anonymized_disk' => 'local',
            'anonymized_path' => $anonymized,
        ])->save();

        $this->actingAs($user)
            ->delete(route('candidate.documents.destroy', $document->id))
            ->assertRedirect();

        Storage::disk('local')->assertMissing($original);
        Storage::disk('local')->assertMissing($anonymized);
        $this->assertDatabaseMissing('candidate_documents', ['id' => $document->id]);
    }

    public function test_private_storage_helper_rejects_a_root_inside_public_storage(): void
    {
        $root = storage_path('app/public/linktence-private-test');
        File::ensureDirectoryExists($root);
        config([
            'filesystems.disks.exposed_test' => [
                'driver' => 'local',
                'root' => $root,
                'serve' => false,
                'throw' => false,
            ],
        ]);

        $this->assertFalse(app(\App\Services\PrivateLocalStorage::class)->isPrivateDisk('exposed_test'));

        File::deleteDirectory($root);
    }

    public function test_private_storage_rejects_symlink_that_escapes_the_private_root(): void
    {
        $root = storage_path('app/linktence-private-root-test');
        $outside = storage_path('app/linktence-outside-test.txt');
        File::ensureDirectoryExists($root);
        File::put($outside, 'outside private root');
        $link = $root . DIRECTORY_SEPARATOR . 'linked-secret.txt';

        if (! @symlink($outside, $link)) {
            File::delete($outside);
            File::deleteDirectory($root);
            $this->markTestSkipped('Symlinks are unavailable in this test environment.');
        }

        config([
            'filesystems.disks.symlink_test' => [
                'driver' => 'local',
                'root' => $root,
                'serve' => false,
                'throw' => false,
            ],
        ]);

        try {
            $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
            app(\App\Services\PrivateLocalStorage::class)->assertFile('symlink_test', 'linked-secret.txt');
        } finally {
            File::delete($link);
            File::delete($outside);
            File::deleteDirectory($root);
        }
    }

    public function test_docx_extractor_rejects_oversized_xml_before_decompression(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The ZIP extension is required for DOCX safety tests.');
        }

        Storage::fake('local');
        config(['talentmatch.private_cv_disk' => 'local']);
        [$user, $profile] = $this->candidate();

        $path = 'candidate-cvs/' . $profile->id . '/zip-bomb.docx';
        Storage::disk('local')->makeDirectory(dirname($path));
        $absolutePath = Storage::disk('local')->path($path);

        $zip = new ZipArchive();
        $this->assertSame(true, $zip->open($absolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $this->assertTrue($zip->addFromString('word/document.xml', str_repeat('A', 10 * 1024 * 1024 + 1)));
        $this->assertTrue($zip->close());

        $document = CandidateDocument::create([
            'candidate_profile_id' => $profile->id,
            'document_type' => 'cv',
            'original_disk' => 'local',
            'original_path' => $path,
            'original_filename' => 'zip-bomb.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => filesize($absolutePath),
            'processing_status' => 'review_required',
        ]);

        $result = app(LocalCvTextExtractor::class)->extract($document);

        $this->assertSame('review_required', $result['status']);
        $this->assertSame('docx_content_missing_or_too_large', $result['reason_code']);
    }
}
