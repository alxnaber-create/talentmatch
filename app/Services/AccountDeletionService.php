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
                    foreach ((array) json_decode($assessment->audio_paths, true) as $path) {
                        if (is_string($path) && $path !== '') {
                            $files[] = ['disk' => config('talentmatch.private_cv_disk', 'local'), 'path' => $path];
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
                }

                DB::table('candidate_notifications')->where('candidate_profile_id', $profile->id)->delete();
                DB::table('candidate_language_assessments')->where('candidate_profile_id', $profile->id)->delete();
                DB::table('candidate_documents')->where('candidate_profile_id', $profile->id)->delete();
                DB::table('candidate_identities')->where('candidate_profile_id', $profile->id)->delete();

                // Keep only minimal consent evidence linked to a pseudonymized profile.
                DB::table('privacy_consents')->where('candidate_profile_id', $profile->id)->update([
                    'capture_ip_hash' => null,
                    'policy_text' => null,
                    'updated_at' => now(),
                ]);

                DB::table('candidate_profiles')->where('id', $profile->id)->update([
                    'public_id' => 'DEL' . strtoupper(Str::random(5)),
                    'native_language' => 'zz',
                    'headline' => null,
                    'summary' => null,
                    'city' => null,
                    'country_code' => null,
                    'availability' => null,
                    'visibility' => 'private',
                    'skills' => null,
                    'languages' => null,
                    'years_experience' => null,
                    'updated_at' => now(),
                ]);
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

            DB::table('users')->where('id', $lockedUser->id)->update([
                'name' => 'Compte supprimé',
                'email' => 'deleted+' . $lockedUser->id . '@deleted.linktence.invalid',
                'password' => Hash::make(Str::random(64)),
                'email_verified_at' => null,
                'remember_token' => null,
                'status' => 'deleted',
                'updated_at' => now(),
            ]);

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
        $record = DB::table('account_deletion_records')->where('id', $recordId)->first();
        if (!$record || $record->status === 'completed') {
            return true;
        }

        $failures = [];
        foreach ((array) json_decode($record->file_paths ?: '[]', true) as $file) {
            $disk = $file['disk'] ?? null;
            $path = $file['path'] ?? null;
            if (!is_string($disk) || !is_string($path) || $path === '') {
                continue;
            }

            try {
                $privateDisk = app(PrivateLocalStorage::class);
                if (!$privateDisk->isPrivateDisk($disk)) {
                    $failures[] = 'Un fichier référencé sur un disque non privé nécessite une vérification manuelle.';
                    continue;
                }
                if (Storage::disk($disk)->exists($path) && !Storage::disk($disk)->delete($path)) {
                    $failures[] = 'La suppression d’un fichier privé a échoué.';
                }
            } catch (Throwable $exception) {
                report($exception);
                $failures[] = 'Une erreur technique a empêché la suppression complète des fichiers.';
            }
        }

        $complete = $failures === [];
        DB::table('account_deletion_records')->where('id', $recordId)->update([
            'status' => $complete ? 'completed' : 'pending',
            'file_paths' => $complete ? null : $record->file_paths,
            'failure_details' => $complete ? null : implode(' ', array_unique($failures)),
            'completed_at' => $complete ? now() : null,
            'updated_at' => now(),
        ]);

        return $complete;
    }

    public function retryPending(): int
    {
        $records = DB::table('account_deletion_records')->where('status', 'pending')->orderBy('id')->limit(100)->pluck('id');
        $completed = 0;
        foreach ($records as $recordId) {
            if ($this->processRecord((int) $recordId)) {
                $completed++;
            }
        }
        return $completed;
    }
}
