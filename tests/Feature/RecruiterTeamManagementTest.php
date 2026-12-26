<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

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

    public function test_owner_can_invite_verified_recruiter_and_invitation_is_stored(): void
    {
        Mail::fake();
        [$owner, $company] = $this->companyAndOwner();
        User::create(['name' => 'Teammate', 'email' => 'teammate@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);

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
        $invitee = User::create(['name' => 'Invitee', 'email' => 'invitee@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);
        $invitation = CompanyInvitation::create([
            'company_id' => $company->id, 'invited_by_user_id' => $owner->id,
            'email' => $invitee->email, 'role' => 'admin', 'token_hash' => hash('sha256', 'secret-token'),
            'expires_at' => now()->addDays(7),
        ]);

        $this->actingAs($invitee)->get(route('recruiter.team.invitation', 'secret-token'))->assertOk();
        $this->actingAs($invitee)->post(route('recruiter.team.accept', 'secret-token'))->assertRedirect(route('recruiter.dashboard'));

        $this->assertDatabaseHas('company_members', ['company_id' => $company->id, 'user_id' => $invitee->id, 'role' => 'admin', 'status' => 'active']);
        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_non_admin_member_cannot_manage_team(): void
    {
        [$owner, $company] = $this->companyAndOwner();
        $recruiter = User::create(['name' => 'Recruiter', 'email' => 'regular-member@example.test', 'password' => 'password', 'account_type' => 'recruiter', 'status' => 'active', 'email_verified_at' => now()]);
        CompanyMember::create(['company_id' => $company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'status' => 'active']);

        $this->actingAs($recruiter)->get(route('recruiter.team.index'))->assertForbidden();
    }
}
