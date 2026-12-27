<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function transferOwnership(Request $request, int $company): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'successor_user_id' => ['required', 'integer', 'different:'.(string) $request->user()->id],
        ]);

        DB::transaction(function () use ($request, $company, $data) {
            $item = Company::query()->whereKey($company)->lockForUpdate()->firstOrFail();
            abort_unless((int) $item->created_by === (int) $request->user()->id, 403, 'Seul le propriétaire actuel peut transférer cette entreprise.');

            $successor = User::query()->whereKey($data['successor_user_id'])
                ->where('account_type', 'recruiter')->where('status', 'active')
                ->whereNotNull('email_verified_at')->firstOrFail();
            $membership = CompanyMember::query()->where('company_id', $item->id)
                ->where('user_id', $successor->id)->where('status', 'active')
                ->lockForUpdate()->firstOrFail();

            $currentOwnerMembership = CompanyMember::query()->where('company_id', $item->id)
                ->where('user_id', $request->user()->id)->lockForUpdate()->first();

            $item->update(['created_by' => $successor->id]);
            $membership->update(['role' => 'owner']);
            if ($currentOwnerMembership) {
                $currentOwnerMembership->update(['role' => 'admin']);
            }

            // Offers retain their recruitment history but must reference a live owner
            // before the former owner can be anonymized.
            DB::table('job_offers')->where('company_id', $item->id)
                ->where('created_by', $request->user()->id)
                ->update(['created_by' => $successor->id, 'updated_at' => now()]);

            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'company_id' => $item->id,
                'action' => 'company.ownership_transferred',
                'subject_type' => 'company',
                'subject_id' => $item->id,
                'metadata' => json_encode(['successor_user_id' => $successor->id], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'La propriété de l’entreprise a été transférée. Vous pouvez maintenant poursuivre la suppression de votre compte.');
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
