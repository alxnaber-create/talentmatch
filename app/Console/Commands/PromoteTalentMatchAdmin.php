<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PromoteTalentMatchAdmin extends Command
{
    protected $signature = 'talentmatch:make-admin {email : Existing verified account email}';
    protected $description = 'Promote an existing verified TalentMatch account to administrator';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            $this->error('Aucun compte ne correspond à cette adresse.');
            return self::FAILURE;
        }

        if (!$user->email_verified_at) {
            $this->error('Cette adresse doit être vérifiée avant la promotion.');
            return self::FAILURE;
        }

        if ($user->status !== 'active') {
            $this->error('Le compte doit être actif.');
            return self::FAILURE;
        }

        if (!$this->confirm("Promouvoir {$email} au rôle administrateur ?")) {
            $this->info('Opération annulée.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($user) {
            DB::table('users')->where('id', $user->id)->update([
                'account_type' => 'admin',
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => null,
                'action' => 'admin.role_granted',
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'metadata' => json_encode(['method' => 'artisan_command'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        $this->info('Rôle administrateur attribué. Ajoutez maintenant cette adresse à TALENTMATCH_ADMIN_EMAILS dans Laravel Cloud.');
        return self::SUCCESS;
    }
}
