<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Mail\CompanyOwnershipTransferRequested;
use App\Services\AccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountDeletionController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        abort_unless(in_array($user->account_type, ['candidate', 'recruiter'], true), 403, 'La suppression d’un compte administrateur doit être traitée par une procédure distincte.');
        $companies = Company::query()
            ->where('created_by', $user->id)->where('status', '!=', 'closed')
            ->with(['members' => fn ($query) => $query->where('status', 'active')->with('user'), 'subscription'])
            ->get();

        return view('account.deletion', compact('user', 'companies'));
    }

    public function requestOwnershipTransfer(Request $request, int $company): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'successor_user_id' => ['required', 'integer', 'different:'.(string) $request->user()->id],
        ]);

        $companyItem = Company::query()->whereKey($company)->where('created_by', $request->user()->id)->firstOrFail();
        abort_if($companyItem->status === 'closed', 409, 'Une entreprise fermée ne peut pas être transférée.');
        $successor = User::query()->whereKey($data['successor_user_id'])
            ->where('account_type', 'recruiter')->where('status', 'active')
            ->whereNotNull('email_verified_at')->firstOrFail();

        CompanyMember::query()->where('company_id', $companyItem->id)
            ->where('user_id', $successor->id)->where('status', 'active')->firstOrFail();

        $token = Str::random(64);
        $requestId = DB::transaction(function () use ($companyItem, $successor, $request, $token) {
            DB::table('company_ownership_transfer_requests')
                ->where('company_id', $companyItem->id)
                ->whereNull('accepted_at')
                ->delete();

            return DB::table('company_ownership_transfer_requests')->insertGetId([
                'company_id' => $companyItem->id,
                'from_user_id' => $request->user()->id,
                'to_user_id' => $successor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $confirmationUrl = URL::temporarySignedRoute(
            'account.company.transfer.confirm.show',
            now()->addHours(48),
            ['transferRequest' => $requestId, 'token' => $token]
        );

        try {
            Mail::to($successor->email)->send(new CompanyOwnershipTransferRequested(
                $companyItem->name,
                $request->user()->name,
                $confirmationUrl
            ));
        } catch (\Throwable) {
            DB::table('company_ownership_transfer_requests')->where('id', $requestId)->delete();
            throw ValidationException::withMessages([
                'successor_user_id' => 'Le courriel de confirmation n’a pas pu être envoyé. Aucun transfert n’a été effectué ; réessayez plus tard.',
            ]);
        }

        return back()->with('status', 'Une demande de confirmation a été envoyée au membre choisi. La propriété ne sera transférée qu’après son acceptation dans les 48 heures.');
    }

    public function showOwnershipTransferConfirmation(Request $request, int $transferRequest, string $token): View
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);

        $pending = DB::table('company_ownership_transfer_requests')
            ->where('id', $transferRequest)
            ->first();

        abort_unless($pending, 404);
        abort_unless((int) $pending->to_user_id === (int) $request->user()->id, 403);
        abort_unless(hash_equals($pending->token_hash, hash('sha256', $token)), 403);
        abort_if($pending->accepted_at !== null, 409, 'Cette demande a déjà été traitée.');
        abort_if(now()->greaterThanOrEqualTo($pending->expires_at), 410, 'Cette demande de transfert a expiré.');

        $company = Company::query()->whereKey($pending->company_id)->firstOrFail();
        abort_if($company->status === 'closed', 409, 'Une entreprise fermée ne peut pas être transférée.');
        abort_unless((int) $company->created_by === (int) $pending->from_user_id, 409, 'Le propriétaire de cette entreprise a changé depuis la demande.');

        $requester = User::query()->whereKey($pending->from_user_id)->firstOrFail();
        return view('account.company-transfer-confirm', [
            'company' => $company,
            'requester' => $requester,
            'confirmationUrl' => $request->fullUrl(),
        ]);
    }

    public function confirmOwnershipTransfer(Request $request, int $transferRequest, string $token): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);

        DB::transaction(function () use ($request, $transferRequest, $token) {
            $pending = DB::table('company_ownership_transfer_requests')
                ->where('id', $transferRequest)
                ->lockForUpdate()
                ->first();

            abort_unless($pending, 404);
            abort_unless((int) $pending->to_user_id === (int) $request->user()->id, 403);
            abort_unless(hash_equals($pending->token_hash, hash('sha256', $token)), 403);
            abort_if($pending->accepted_at !== null, 409, 'Cette demande a déjà été traitée.');
            abort_if(now()->greaterThanOrEqualTo($pending->expires_at), 410, 'Cette demande de transfert a expiré.');

            $item = Company::query()->whereKey($pending->company_id)->lockForUpdate()->firstOrFail();
            abort_if($item->status === 'closed', 409, 'Une entreprise fermée ne peut pas être transférée.');
            abort_unless((int) $item->created_by === (int) $pending->from_user_id, 409, 'Le propriétaire de cette entreprise a changé depuis la demande.');

            $successor = User::query()->whereKey($request->user()->id)
                ->where('account_type', 'recruiter')->where('status', 'active')
                ->whereNotNull('email_verified_at')->firstOrFail();

            $membership = CompanyMember::query()->where('company_id', $item->id)
                ->where('user_id', $successor->id)->where('status', 'active')
                ->lockForUpdate()->firstOrFail();

            $currentOwnerMembership = CompanyMember::query()->where('company_id', $item->id)
                ->where('user_id', $pending->from_user_id)->lockForUpdate()->first();

            $item->update(['created_by' => $successor->id]);
            $membership->update(['role' => 'owner']);
            if ($currentOwnerMembership) {
                $currentOwnerMembership->update(['role' => 'admin']);
            }

            DB::table('job_offers')->where('company_id', $item->id)
                ->where('created_by', $pending->from_user_id)
                ->update(['created_by' => $successor->id, 'updated_at' => now()]);

            DB::table('company_ownership_transfer_requests')
                ->where('company_id', $item->id)
                ->whereNull('accepted_at')
                ->where('id', '!=', $pending->id)
                ->delete();

            DB::table('company_ownership_transfer_requests')->where('id', $pending->id)->update([
                'accepted_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $successor->id,
                'company_id' => $item->id,
                'action' => 'company.ownership_transfer_accepted',
                'subject_type' => 'company',
                'subject_id' => $item->id,
                'metadata' => json_encode([
                    'previous_owner_user_id' => (int) $pending->from_user_id,
                    'new_owner_user_id' => $successor->id,
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('account.deletion.show')
            ->with('status', 'Vous avez accepté le transfert. Vous êtes maintenant propriétaire de l’entreprise.');
    }

    public function closeCompany(Request $request, int $company): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $request->validate(['current_password' => ['required', 'current_password']]);
        DB::transaction(function () use ($request, $company) {
            $item = Company::query()->whereKey($company)->lockForUpdate()->firstOrFail();
            abort_unless((int) $item->created_by === (int) $request->user()->id, 403);
            abort_if($item->status === 'closed', 409, 'Cette entreprise est déjà fermée.');

            $otherActiveMembers = CompanyMember::query()->where('company_id', $item->id)
                ->where('status', 'active')->where('user_id', '!=', $request->user()->id)->exists();
            abort_if($otherActiveMembers, 409, 'Transférez la propriété à un membre actif avant de fermer cette entreprise.');

            // Lock the billing row so a concurrent webhook cannot change the
            // subscription state while company closure is being committed.
            $subscription = DB::table('company_subscriptions')
                ->where('company_id', $item->id)
                ->lockForUpdate()
                ->first();
            abort_if($subscription && in_array($subscription->status, ['active', 'trialing', 'past_due', 'unpaid', 'incomplete', 'paused'], true), 409,
                'Annulez d’abord l’abonnement dans le portail de facturation et attendez la confirmation Stripe avant de fermer l’entreprise.');

            // Keep the former owner as a pseudonymized tombstone to preserve the
            // immutable creator foreign key without retaining their identity.
            $item->update(['status' => 'closed']);
            DB::table('job_offers')->where('company_id', $item->id)->update(['status' => 'closed', 'updated_at' => now()]);
            DB::table('candidate_cv_access_grants')->where('company_id', $item->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('candidate_cv_publications')->where('company_id', $item->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('company_invitations')->where('company_id', $item->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('company_members')->where('company_id', $item->id)->update(['status' => 'inactive', 'updated_at' => now()]);
            DB::table('company_ownership_transfer_requests')->where('company_id', $item->id)->whereNull('accepted_at')->delete();

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $item->id,
                'action' => 'company.closed',
                'subject_type' => 'company',
                'subject_id' => $item->id,
                'metadata' => json_encode(['reason' => 'owner_account_deletion'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Entreprise fermée. Les offres et accès associés ont été désactivés.');
    }

    public function destroy(Request $request, AccountDeletionService $deletions): RedirectResponse
    {
        abort_unless(in_array($request->user()->account_type, ['candidate', 'recruiter'], true), 403, 'La suppression d’un compte administrateur doit être traitée par une procédure distincte.');
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_if(Company::query()->where('created_by', $request->user()->id)->where('status', '!=', 'closed')->exists(), 409,
            'Transférez ou fermez chaque entreprise dont vous êtes propriétaire avant de supprimer votre compte.');

        $recordId = $deletions->delete($request->user());

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $record = DB::table('account_deletion_records')->where('id', $recordId)->first();
        if ($record && $record->status !== 'completed') {
            return redirect()->route('home')->with('status',
                'Votre compte est désactivé et les données de profil ont été effacées ou anonymisées. La suppression de certains fichiers privés est en attente d’une nouvelle tentative technique.');
        }

        return redirect()->route('home')->with('status',
            'Votre compte a été supprimé. Les données de profil et fichiers personnels ont été effacés ou anonymisés ; certains éléments peuvent être conservés lorsqu’une obligation légale le justifie.');
    }
}
