<?php

namespace Tests\\Feature;

use App\\Models\\Company;
use App\\Models\\CompanyInvitation;
use App\\Models\\CompanyMember;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Mail;
use Tests\\TestCase;

class RecruiterTeamManagementTest extends TestCase
{
    use RefreshDatabase;

    private function companyAndOwner(): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'team-owner@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);
        $company = Company::create(['name' => 'Team Company', 'slug' => 'team-company', 'status' => 'verified', 'created_by' => $owner->id]);
        $membership = CompanyMember::create(['company_id' => $company->id, 'user_id' => $owner->id, 'role' => 'owner', 'status' => 'active']);
        return [$owner, $company, $membership];
    }

    private function invitee(string $email = 'invitee@example.test'): User
    {
        return User::create(['name' => 'Invitee', 'email' => $email, 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);
    }

    private function invitation(Company $company, User $owner, string $email, string $token = 'secret-token'): CompanyInvitation
    {
        return CompanyInvitation::create([
            'company_id' => $company->id, 'invited_by_user_id' => $owner->id,
            'email' => $email, 'role' => 'admin', 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);
    }

    public function test_owner_can_invite_verified_recruiter_and_invitation_is_stored(): void
    {
        Mail::fake();
        [$owner, $company] = $this->companyAndOwner();
        $this->invitee('teammate@example.test');

        $this->actingAs($owner)->post(route('recruiter.team.invite'), [
            'email' => 'TEAMMATE@example.test', 'role' => 'recruiter',
        ])->assertRedirect();

        $this->assertDatabaseHas('company_invitations', [
            'company_id' => $company->id, 'email' => 'teammate@example.test',
            'role' => 'recruiter', 'invited_by_user_id' => $owner->id,
        ]);
    }

    public function test_invitation_can_only_be_accepted_by_the_invited_verified_account(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $invitee = $this->invitee();
        $invitation = $this->invitation($company, $owner, $invitee->email);

        $this->actingAs($invitee)->get(route('recruiter.team.invitation', 'secret-token'))->assertOk();
        $this->actingAs($invitee)->post(route('recruiter.team.accept', 'secret-token'))->assertRedirect(route('recruiter.dashboard'));

        $this->assertDatabaseHas('company_members', ['company_id' => $company->id, 'user_id' => $invitee->id, 'role' => 'admin', 'status' => 'active']);
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_accepting_invitation_reactivates_an_existing_inactive_membership(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $invitee = $this->invitee();
        $member = CompanyMember::create(['company_id' => $company->id, 'user_id' => $invitee->id, 'role' => 'recruiter', 'status' => 'inactive']);
        $this->invitation($company, $owner, $invitee->email);

        $this->actingAs($invitee)->post(route('recruiter.team.accept', 'secret-token'))->assertRedirect(route('recruiter.dashboard'));

        $this->assertSame('active', $member->fresh()->status);
        $this->assertSame('admin', $member->fresh()->role);
    }

    public function test_duplicate_active_invitation_is_rejected(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $this->invitee();
        $this->invitation($company, $owner, 'invitee@example.test');

        $this->actingAs($owner)->post(route('recruiter.team.invite'), [
            'email' => 'invitee@example.test', 'role' => 'recruiter',
        ])->assertStatus(422);
    }

    public function test_owner_can_revoke_an_invitation_and_its_link_becomes_invalid(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $invitation = $this->invitation($company, $owner, 'invitee@example.test');

        $this->actingAs($owner)->delete(route('recruiter.team.invitation.revoke', $invitation->id))->assertRedirect();
        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->actingAs($this->invitee())->get(route('recruiter.team.invitation', 'secret-token'))->assertStatus(410);
    }

    public function test_owner_can_resend_an_invitation_and_old_link_is_invalidated(): void
    {
        Mail::fake();
        [$owner, $company] = $this->companyAndOwner();
        $invitation = $this->invitation($company, $owner, 'invitee@example.test');
        $oldHash = $invitation->token_hash;

        $this->actingAs($owner)->post(route('recruiter.team.invitation.resend', $invitation->id))->assertRedirect();

        $this->assertNotSame($oldHash, $invitation->fresh()->token_hash);
        $this->assertTrue($invitation->fresh()->expires_at->greaterThan(now()->addDays(6)));
    }

    public function test_non_admin_member_cannot_manage_team(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $recruiter = User::create(['name' => 'Recruiter', 'email' => 'regular-member@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'status' => 'active']);

        $this->actingAs($recruiter)->get(route('recruiter.team.index'))->assertForbidden();
    }
}
