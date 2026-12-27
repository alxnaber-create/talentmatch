<?php

namespace App\Http\Controllers;

use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use App\Services\BillingService;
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

    private function invitationUrl(string $token): string
    {
        return route('recruiter.team.invitation', ['token' => $token]);
    }

    private function sendInvitation(CompanyInvitation $invitation, string $token): void
    {
        $url = $this->invitationUrl($token);
        $locale = User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($invitation->email)])->value('preferred_locale') ?: 'fr';
        $locale = in_array($locale, ['fr', 'en', 'de', 'es'], true) ? $locale : 'fr';
        Mail::raw(__('notifications.team_invite_body', ['company' => $invitation->company->name, 'url' => $url], $locale), function ($message) use ($invitation, $locale) {
            $message->to($invitation->email)->subject(__('notifications.team_invite_subject', ['company' => $invitation->company->name], $locale));
        });
    }

    public function index(Request $request): View
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $company = $membership->company;
        $members = CompanyMember::with('user')->where('company_id', $company->id)->where('status', 'active')
            ->orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")->get();
        $invitations = CompanyInvitation::where('company_id', $company->id)
            ->whereNull('accepted_at')->whereNull('revoked_at')->latest()->get();
        return view('recruiter.team.index', compact('company', 'members', 'invitations'));
    }

    public function invite(Request $request, BillingService $billing): RedirectResponse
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

        $token = Str::random(64);
        $invitation = DB::transaction(function () use ($billing, $membership, $user, $email, $data, $request, $token) {
            // The company row serializes invitations and acceptances so two concurrent
            // requests cannot both consume the same remaining seat.
            $billing->assertCanInviteMember($membership->company);

            abort_if(CompanyMember::where('company_id', $membership->company_id)->where('user_id', $user->id)->where('status', 'active')->exists(), 422, 'Cette personne est déjà membre de l’entreprise.');
            abort_if(CompanyInvitation::where('company_id', $membership->company_id)->whereRaw('LOWER(email) = ?', [$email])
                ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists(),
                422, 'Une invitation est déjà en attente pour cette adresse e-mail.');

            return CompanyInvitation::create([
                'company_id' => $membership->company_id,
                'invited_by_user_id' => $request->user()->id,
                'email' => $email,
                'role' => $data['role'],
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
        });
        try {
            $this->sendInvitation($invitation, $token);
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
        abort_unless($request->user()->account_type === 'recruiter' && $request->user()->status === 'active' && $request->user()->hasVerifiedEmail(), 403);
        $invitation = CompanyInvitation::where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'Cette invitation n’est plus valide.');
        abort_unless(mb_strtolower($request->user()->email) === mb_strtolower($invitation->email), 403, 'Cette invitation a été envoyée à une autre adresse e-mail.');
        abort_unless($invitation->company->status === 'verified', 409, 'Cette entreprise n’accepte actuellement aucune nouvelle adhésion.');
        return view('recruiter.team.accept', compact('invitation', 'token'));
    }

    public function accept(Request $request, string $token, BillingService $billing): RedirectResponse
    {
        abort_unless($request->user()->account_type === 'recruiter' && $request->user()->status === 'active' && $request->user()->hasVerifiedEmail(), 403);
        $invitation = CompanyInvitation::where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->revoked_at || $invitation->expires_at->isPast(), 410, 'Cette invitation n’est plus valide.');
        abort_unless(mb_strtolower($request->user()->email) === mb_strtolower($invitation->email), 403, 'Cette invitation a été envoyée à une autre adresse e-mail.');

        DB::transaction(function () use ($request, $invitation, $billing) {
            $lockedInvitation = CompanyInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedInvitation->accepted_at || $lockedInvitation->revoked_at || $lockedInvitation->expires_at->isPast(), 410, 'Cette invitation n’est plus valide.');
            $company = $lockedInvitation->company;
            abort_unless($company->status === 'verified', 409, 'Cette entreprise n’accepte actuellement aucune nouvelle adhésion.');
            $billing->assertCanAcceptInvitation($company);
            $member = CompanyMember::firstOrNew([
                'company_id' => $lockedInvitation->company_id,
                'user_id' => $request->user()->id,
            ]);
            $member->role = $lockedInvitation->role;
            $member->status = 'active';
            $member->save();

            $lockedInvitation->update(['accepted_at' => now()]);
            DB::table('audit_logs')->insert([
                'actor_user_id' => $request->user()->id, 'company_id' => $lockedInvitation->company_id,
                'action' => 'company.invitation_accepted', 'subject_type' => 'company_invitation',
                'subject_id' => $lockedInvitation->id, 'created_at' => now(),
            ]);
        });
        return redirect()->route('recruiter.dashboard')->with('status', 'Vous avez rejoint l’entreprise ' . $invitation->company->name . '.');
    }

    public function resendInvitation(Request $request, int $invitation): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $pending = CompanyInvitation::where('company_id', $membership->company_id)->whereKey($invitation)
            ->whereNull('accepted_at')->whereNull('revoked_at')->firstOrFail();
        $token = Str::random(64);
        try {
            $this->sendInvitation($pending, $token);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['email' => 'Le nouvel e-mail n’a pas pu être envoyé. L’ancien lien reste inchangé.']);
        }
        $pending->update(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $membership->company_id,
            'action' => 'company.invitation_resent', 'subject_type' => 'company_invitation',
            'subject_id' => $pending->id, 'created_at' => now(),
        ]);
        return back()->with('status', 'Une nouvelle invitation a été envoyée. L’ancien lien est désormais invalide.');
    }

    public function revokeInvitation(Request $request, int $invitation): RedirectResponse
    {
        $membership = $this->membership($request);
        $this->manager($membership);
        $pending = CompanyInvitation::where('company_id', $membership->company_id)->whereKey($invitation)
            ->whereNull('accepted_at')->whereNull('revoked_at')->firstOrFail();
        $pending->update(['revoked_at' => now()]);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $request->user()->id, 'company_id' => $membership->company_id,
            'action' => 'company.invitation_revoked', 'subject_type' => 'company_invitation',
            'subject_id' => $pending->id, 'created_at' => now(),
        ]);
        return back()->with('status', 'Invitation révoquée.');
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
