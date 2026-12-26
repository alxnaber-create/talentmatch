<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RecruiterTeamController extends Controller
{
    private function membership(Request $request): CompanyMember
    {
        abort_unless($request->user()->account_type === 'recruiter', 403);
        $memberships = $request->user()->companyMemberships()->with('company')
            ->where('status', 'active')
            ->whereHas('company', fn ($query) => $query->where('status', 'verified'))
            ->get();
        abort_unless($memberships->count() === 1, 403, 'Un seul rattachement à une entreprise vérifiée est requis.');
        return $memberships->first();
    }

    private function manager(CompanyMember $membership): void
    {
        abort_unless(in_array($membership->role, ['owner', 'admin'], true), 403, 'Seuls les propriétaires et administrateurs peuvent gérer l’équipe.');
    }

    public function index(Request $request): View
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $company = $membership->company;
        $members = CompanyMember::with('user')->where('company_id', $company->id)->where('status', 'active')->orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")->get();
        $invitations = CompanyInvitation::where('company_id', $company->id)->whereNull('accepted_at')->whereNull('revoked_at')->latest()->get();
        return view('recruiter.team.index', compact('company', 'members', 'invitations'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', 'in:admin,recruiter'],
        ]);
        $email = mb_strtolower($data['email']);
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        abort_unless($user && $user->account_type === 'recruiter' && $user->status === 'active' && $user->hasVerifiedEmail(), 422, 'Le collaborateur doit déjà posséder un compte recruteur actif et une adresse e-mail vérifiée.');
        abort_if(CompanyMember::where('company_id', $membership->company_id)->where('user_id', $user->id)->where('status', 'active')->exists(), 422, 'Cette personne est déjà membre de l’entreprise.');

        $token = Str::random(64);
        $invitation = CompanyInvitation::create([
            'company_id' => $membership->company_id,
            'invited_by_user_id' => $request->user()->id,
            'email' => $email,
            'role' => $data['role'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);
        $url = route('recruiter.team.accept', ['token' => $token]);
        try {
            Mail::raw("Vous êtes invité à rejoindre l’équipe {$membership->company->name} sur TalentMatch. Connectez-vous avec cette adresse e-mail puis acceptez l’invitation : {$url}\n\nCe lien expire dans 7 jours.", function ($message) use ($email, $membership) {
                $message->to($email)->subject('Invitation à rejoindre ' . $membership->company->name . ' sur TalentMatch');
            });
        } catch (\Throwable $exception) {
            $invitation->delete();
            report($exception);
            return back()->withErrors(['email' => 'L’e-mail d’invitation n’a pas pu être envoyé. Vérifiez la configuration de messagerie.'])->withInput();
        }

        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $membership->company_id,
            'action' => 'company.member_invited', 'subject_type' => 'company_invitation', 'subject_id' => $invitation->id,
            'metadata' => json_encode(['role' => $data['role']], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        return back()->with('status', 'Invitation envoyée. Elle expire dans sept jours.');
    }

    public function showInvitation(Request $request, string $token): View
    {
        abort_unless($request->user()->account_type === 'recruiter' && $request->user()->hasVerifiedEmail(), 403);
        $invitation = CompanyInvitation::where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'Cette invitation n’est plus valide.');
        abort_unless(mb_strtolower($request->user()->email) === mb_strtolower($invitation->email), 403, 'Cette invitation a été envoyée à une autre adresse e-mail.');
        return view('recruiter.team.accept', compact('invitation', 'token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter' && $request->user()->hasVerifiedEmail(), 403);
        $invitation = CompanyInvitation::where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'Cette invitation n’est plus valide.');
        abort_unless(mb_strtolower($request->user()->email) === mb_strtolower($invitation->email), 403, 'Cette invitation a été envoyée à une autre adresse e-mail.');

        DB::transaction(function () use ($request, $invitation) {
            CompanyMember::firstOrCreate(
                ['company_id' => $invitation->company_id, 'user_id' => $request->user()->id],
                ['role' => $invitation->role, 'status' => 'active']
            );
            $invitation->update(['accepted_at' => now()]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id, 'company_id' => $invitation->company_id,
                'action' => 'company.invitation_accepted', 'subject_type' => 'company_invitation',
                'subject_id' => $invitation->id, 'created_at' => now(),
            ]);
        });
        return redirect()->route('recruiter.dashboard')->with('status', 'Vous avez rejoint l’entreprise ' . $invitation->company->name . '.');
    }

    public function updateRole(Request $request, int $member): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $data = $request->validate(['role' => ['required', 'in:admin,recruiter']]);
        $target = CompanyMember::where('company_id', $membership->company_id)->whereKey($member)->firstOrFail();
        abort_unless($target->role !== 'owner', 403, 'Le rôle du propriétaire ne peut pas être modifié.');
        $target->update(['role' => $data['role']]);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $membership->company_id,
            'action' => 'company.member_role_updated', 'subject_type' => 'company_member', 'subject_id' => $target->id,
            'metadata' => json_encode(['role' => $data['role']], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        return back()->with('status', 'Rôle du collaborateur mis à jour.');
    }

    public function remove(Request $request, int $member): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $target = CompanyMember::where('company_id', $membership->company_id)->whereKey($member)->firstOrFail();
        abort_unless($target->role !== 'owner', 403, 'Le propriétaire ne peut pas être retiré de l’entreprise.');
        $target->update(['status' => 'inactive']);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $membership->company_id,
            'action' => 'company.member_removed', 'subject_type' => 'company_member', 'subject_id' => $target->id,
            'created_at' => now(),
        ]);
        return back()->with('status', 'Accès du collaborateur désactivé.');
    }
}
