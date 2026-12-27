<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class AccountDeletionService
{
    public function delete(User $user): int
    {
        $recordId = DB::transaction(function () use ($user) {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedUser->status === 'active', 409, 'Ce compte est déjà en cours de suppression ou indisponible.');

            $ownedCompanies = DB::table('companies')->where('created_by', $lockedUser->id)->where('status', '!=', 'closed')->exists();
            abort_if($ownedCompanies, 409, 'Transférez la propriété ou fermez chaque entreprise avant de supprimer ce compte.');

            $files = [];
            $profile = DB::table('candidate_profiles')->where('user_id', $lockedUser->id)->lockForUpdate()->first();

            if ($profile) {
                $documents = DB::table('candidate_documents')->where('candidate_profile_id', $profile->id)->get();
                foreach ($documents as $document) {
                    $files[] = ['disk' => $document->original_disk, 'path' => $document->original_path];
                    if ($document->anonymized_disk && $document->anonymized_path) {
                        $files[] = ['disk' => $document->anonymized_disk, 'path' => $document->anonymized_path];
                    }
                }

                $assessment = DB::table('candidate_language_assessments')->where('candidate_profile_id', $profile->id)->first();
                if ($assessment && $assessment->audio_paths) {
                    $audioDisk = config('talentmatch.private_cv_disk', 'local');
                    $audioPaths = json_decode((string) $assessment->audio_paths, true);

                    // Keep malformed or unexpected entries visible to the cleanup
                    // worker instead of silently marking the deletion complete.
                    if (!is_array($audioPaths)) {
                        $files[] = ['disk' => $audioDisk, 'path' => null];
                    } else {
                        foreach ($audioPaths as $path) {
                            if (is_string($path) && $path !== '') {
                                $files[] = ['disk' => $audioDisk, 'path' => $path];
                            } elseif ($path !== null && $path !== '') {
                                $files[] = ['disk' => $audioDisk, 'path' => null];
                            }
                        }
                    }
                }

                $applicationIds = DB::table('applications')->where('candidate_profile_id', $profile->id)->pluck('id');
                if ($applicationIds->isNotEmpty()) {
                    DB::table('candidate_cv_publications')->whereIn('application_id', $applicationIds)->delete();
                    DB::table('candidate_cv_access_grants')->whereIn('application_id', $applicationIds)->update([
                        'revoked_at' => now(), 'candidate_document_id' => null, 'updated_at' => now(),
                    ]);
                    DB::table('application_events')->whereIn('application_id', $applicationIds)->update([
                        'actor_user_id' => null, 'note' => null, 'metadata' => null,
                    ]);
                    // Historical workflow status may be retained, but individual
                    // candidate assessment results are personal data and must not
                    // survive account erasure in a merely pseudonymized form.
                    DB::table('application_language_reviews')->whereIn('application_id', $applicationIds)->update([
                        'fluency_score' => null,
                        'pronunciation_score' => null,
                        'vocabulary_score' => null,
                        'grammar_score' => null,
                        'comprehension_score' => null,
                        'english_level' => null,
                        'native_level' => null,
                        'evidence_notes' => null,
                        'updated_at' => now(),
                    ]);
                    DB::table('application_scorecards')->whereIn('application_id', $applicationIds)->update([
                        'score' => null,
                        'breakdown' => json_encode((object) [], JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                    // Preserve recruitment status history but sever the candidate identity link.
                    DB::table('applications')->whereIn('id', $applicationIds)->update([
                        'candidate_profile_id' => null, 'updated_at' => now(),
                    ]);
                }

                DB::table('candidate_notifications')->where('candidate_profile_id', $profile->id)->delete();

                // Retain only minimal, detached consent evidence. IP hashes and
                // copied policy text are not needed for this limited record.
                DB::table('privacy_consents')->where('candidate_profile_id', $profile->id)->update([
                    'candidate_profile_id' => null,
                    'capture_ip_hash' => null,
                    'policy_text' => null,
                    'updated_at' => now(),
                ]);

                // The profile deletion cascades to its identity, documents,
                // language assessment and now-revoked CV grants.
                DB::table('candidate_profiles')->where('id', $profile->id)->delete();
            }

            $oldEmail = $lockedUser->email;
            DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            DB::table('company_invitations')->where('invited_by_user_id', $lockedUser->id)->update([
                'revoked_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('company_members')->where('user_id', $lockedUser->id)->update([
                'status' => 'inactive', 'updated_at' => now(),
            ]);
            DB::table('application_events')->where('actor_user_id', $lockedUser->id)->update([
                'actor_user_id' => null, 'note' => null, 'metadata' => null,
            ]);
            DB::table('application_language_reviews')->where('reviewed_by_user_id', $lockedUser->id)->update([
                'evidence_notes' => null, 'updated_at' => now(),
            ]);
            DB::table('audit_logs')->where('actor_user_id', $lockedUser->id)->update([
                'actor_user_id' => null, 'ip_hash' => null, 'metadata' => null,
            ]);

            $recordId = DB::table('account_deletion_records')->insertGetId([
                'user_id' => $lockedUser->id,
                'account_type' => $lockedUser->account_type,
                'status' => 'pending',
                'file_paths' => json_encode($files, JSON_THROW_ON_ERROR),
                'requested_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($lockedUser->account_type === 'candidate') {
                // With candidate-profile links removed from applications and
                // consent evidence detached, the candidate login row can be erased.
                DB::table('users')->where('id', $lockedUser->id)->delete();
            } else {
                // Recruiter history still has restrictive creator/reviewer foreign
                // keys. Keep a non-login tombstone with no direct identity.
                DB::table('users')->where('id', $lockedUser->id)->update([
                    'name' => 'Compte supprimé',
                    'email' => 'deleted+' . $lockedUser->id . '@deleted.linktence.invalid',
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => null,
                    'remember_token' => null,
                    'status' => 'deleted',
                    'updated_at' => now(),
                ]);
            }

            DB::table('audit_logs')->insert([
                'actor_user_id' => null,
                'action' => 'account.deletion_requested',
                'subject_type' => 'account_deletion',
                'subject_id' => $recordId,
                'metadata' => json_encode(['account_type' => $lockedUser->account_type], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return $recordId;
        });

        $this->processRecord($recordId);

        return $recordId;
    }

    public function processRecord(int $recordId): bool
    {
        $token = (string) Str::uuid();
        $record = DB::transaction(function () use ($recordId, $token) {
            $record = DB::table('account_deletion_records')
                ->where('id', $recordId)
                ->lockForUpdate()
                ->first();

            if (!$record || $record->status === 'completed') {
                return null;
            }

            $staleBefore = now()->subHour();
            if (
                $record->status === 'processing'
                && $record->processing_started_at
                && \Illuminate\Support\Carbon::parse($record->processing_started_at)->greaterThan($staleBefore)
            ) {
                return null;
            }

            if (!in_array($record->status, ['pending', 'processing'], true)) {
                return null;
            }

            DB::table('account_deletion_records')->where('id', $recordId)->update([
                'status' => 'processing',
                'processing_token' => $token,
                'processing_started_at' => now(),
                'updated_at' => now(),
            ]);

            return $record;
        });

        if (!$record) {
            $status = DB::table('account_deletion_records')->where('id', $recordId)->value('status');
            return $status === 'completed';
        }

        // Storage I/O deliberately happens outside any database transaction.
        // If the process crashes after deleting a file, retrying is safe because
        // a missing file is treated as already deleted.
        $files = json_decode($record->file_paths ?: '[]', true);
        $failures = [];

        if (!is_array($files)) {
            $files = [];
            $failures[] = 'La liste des fichiers à supprimer est illisible et nécessite une vérification manuelle.';
        }

        foreach ($files as $file) {
            if (!is_array($file)) {
                $failures[] = 'Une référence de fichier invalide nécessite une vérification manuelle.';
                continue;
            }

            $disk = $file['disk'] ?? null;
            $path = $file['path'] ?? null;
            if (!is_string($disk) || !is_string($path) || $path === '') {
                $failures[] = 'Une référence de fichier incomplète nécessite une vérification manuelle.';
                continue;
            }

            try {
                $diskConfig = config("filesystems.disks.{$disk}");
                $normalizedPath = str_replace(chr(92), '/', $path);
                if (
                    !is_array($diskConfig)
                    || ($diskConfig['driver'] ?? null) !== 'local'
                    || !is_string($diskConfig['root'] ?? null)
                    || $normalizedPath === ''
                    || str_starts_with($normalizedPath, '/')
                    || str_contains($normalizedPath, chr(0))
                    || count(array_intersect(['.', '..'], explode('/', $normalizedPath))) > 0
                ) {
                    $failures[] = 'Un chemin de fichier non local ou non sûr nécessite une vérification manuelle.';
                    continue;
                }

                // Account erasure must also remove legacy files stored on
                // the public local disk. Resolve the file and enforce containment
                // under that disk's own root so a symlink cannot delete an
                // unrelated file outside the configured storage area.
                $storage = Storage::disk($disk);
                if ($storage->exists($normalizedPath)) {
                    $root = realpath($storage->path(''));
                    $absoluteFile = realpath($storage->path($normalizedPath));

                    if (
                        $root === false
                        || $absoluteFile === false
                        || !is_file($absoluteFile)
                        || !str_starts_with($absoluteFile, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
                    ) {
                        $failures[] = 'Un fichier local est hors de la racine du stockage et nécessite une vérification manuelle.';
                        continue;
                    }

                    if (!$storage->delete($normalizedPath)) {
                        $failures[] = 'La suppression d’un fichier local a échoué.';
                    }
                }
            } catch (Throwable) {
                $failures[] = 'Une erreur technique a empêché la suppression complète des fichiers.';
            }
        }

        $complete = $failures === [];

        return DB::transaction(function () use ($recordId, $token, $record, $complete, $failures): bool {
            $updated = DB::table('account_deletion_records')
                ->where('id', $recordId)
                ->where('status', 'processing')
                ->where('processing_token', $token)
                ->update([
                    'status' => $complete ? 'completed' : 'pending',
                    'file_paths' => $complete ? null : $record->file_paths,
                    'failure_details' => $complete ? null : implode(' ', array_unique($failures)),
                    'processing_token' => null,
                    'processing_started_at' => null,
                    'completed_at' => $complete ? now() : null,
                    'updated_at' => now(),
                ]);

            return $complete && $updated === 1;
        });
    }

    public function retryPending(): int
    {
        $staleBefore = now()->subHour();
        $records = DB::table('account_deletion_records')
            ->where(function ($query) use ($staleBefore) {
                $query->where('status', 'pending')
                    ->orWhere(function ($query) use ($staleBefore) {
                        $query->where('status', 'processing')
                            ->where(function ($query) use ($staleBefore) {
                                $query->whereNull('processing_started_at')
                                    ->orWhere('processing_started_at', '<=', $staleBefore);
                            });
                    });
            })
            ->orderBy('id')
            ->limit(100)
            ->pluck('id');

        $completed = 0;
        foreach ($records as $recordId) {
            if ($this->processRecord((int) $recordId)) {
                $completed++;
            }
        }

        return $completed;
    }
}
