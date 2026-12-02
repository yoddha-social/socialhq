<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Roles;
use Database\Factories\AccountFactory;

/**
 * Social HQ: someone invited who has only their own empty account (no
 * workspace, no other people, no company). Under the production-rules job
 * the account factory gives every account a company, which would make the
 * invitee hold another account.
 */
function emptyAccountInvitee(): User
{
    return AccountFactory::withoutCompany(fn (): User => User::factory()->create(['email' => 'invitee@example.com']));
}

beforeEach(function () {
    $this->account = Account::factory()->create();
    $this->owner = User::factory()->create([
        'account_id' => $this->account->id,
    ]);
    $this->account->update(['owner_id' => $this->owner->id]);
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->owner->id,
    ]);
});

test('show invite displays invite details for guest when not self_hosted', function () {
    config()->set('trypost.self_hosted', false);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'newuser@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->get(route('app.invites.show', $invite));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/AcceptInvite', false)
        ->where('expired', false)
        ->has('invite')
        ->where('invite.token', $invite->token)
        ->where('invite.email', 'newuser@example.com')
        ->where('invite.workspace.name', $this->workspace->name)
        ->missing('invite.account')
    );
});

test('show invite displays invite details for guest when self_hosted (page renders, gate happens on /register)', function () {
    config()->set('trypost.self_hosted', true);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'newuser@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->get(route('app.invites.show', $invite));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/AcceptInvite', false)
        ->where('expired', false)
        ->has('invite')
        ->where('invite.token', $invite->token)
    );
});

test('show invite displays invite details for authenticated user', function () {
    $user = User::factory()->create([
        'email' => 'invitee@example.com',
    ]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->actingAs($user)->get(route('app.invites.show', $invite));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/AcceptInvite', false)
        ->where('expired', false)
        ->has('invite')
    );
});

test('show invite marks expired when workspace is gone without mutating on GET', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'newuser@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->workspace->delete();

    $response = $this->get(route('app.invites.show', $invite));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('auth/AcceptInvite', false)
        ->where('expired', true)
        ->where('invite', null)
    );

    // Prefetch-safe: cleanup is deferred to accept/decline / workspace delete.
    expect(Invite::find($invite->id))->not->toBeNull();
});

test('a link whose secret opens no invite says it doesn’t work', function () {
    $this->get(route('app.invites.show', ['invite' => 'non-existent-secret']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/AcceptInvite')
            ->where('state', 'unknown')
            ->where('invite', null));
});

test('an invite’s id is not a link to it (roles audit R-1)', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'workspaces' => [$this->workspace->id],
    ]);

    $this->get(route('app.invites.show', ['invite' => $invite->id]))
        ->assertInertia(fn ($page) => $page->where('state', 'unknown')->where('invite', null));
});

test('an expired invite says so and who can send it again, and can’t be accepted', function () {
    $user = User::factory()->create(['email' => 'late@example.com']);
    $invite = Invite::factory()->expired()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'late@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->get(route('app.invites.show', $invite))
        ->assertInertia(fn ($page) => $page
            ->where('state', 'expired')
            ->where('inviter', $this->owner->name)
            ->where('workspaceName', $this->workspace->name)
            ->where('invite', null));

    $this->actingAs($user)->post(route('app.invites.accept', $invite))
        ->assertRedirect(route('app.invites.show', $invite))
        ->assertSessionHas('flash.banner', __('socialhq_members.invites.link.expired_flash'));

    expect($this->workspace->members()->whereKey($user->id)->exists())->toBeFalse()
        ->and($invite->fresh()->accepted_at)->toBeNull();
});

test('accept invite requires authentication', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
    ]);

    $response = $this->post(route('app.invites.accept', $invite));

    $response->assertRedirect(route('login'));
});

test('accept invite adds user to account and workspaces', function () {
    $user = emptyAccountInvitee();
    $personalAccountId = $user->account_id;

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.accept', $invite));

    $response->assertRedirect(route('app.calendar'));

    // User should be added to the account
    $user->refresh();
    expect($user->account_id)->toBe($this->account->id);
    expect(Account::find($personalAccountId))->toBeNull();

    // User should be member of workspace
    expect($this->workspace->members()->where('user_id', $user->id)->exists())->toBeTrue();

    // User's current workspace should be updated
    expect($user->current_workspace_id)->toBe($this->workspace->id);

    // Invite should be marked as accepted
    $invite->refresh();
    expect($invite->accepted_at)->not->toBeNull();
});

test('accept invite assigns the exact access from the invite', function (string $access) {
    $user = emptyAccountInvitee();
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        ...membershipPivot($access),
    ]);

    $this->actingAs($user)
        ->post(route('app.invites.accept', $invite))
        ->assertRedirect(route('app.calendar'));

    $pivot = $this->workspace->members()->where('user_id', $user->id)->first()->pivot;

    // Social HQ (roles audit BE-8, R-29): an invite without a role joins as the built-in role its
    // flags match, Admin or Editor, so a TryPost "member who publishes directly" needs approval.
    expect(['is_admin' => (bool) $pivot->is_admin, 'requires_approval' => (bool) $pivot->requires_approval])
        ->toBe(['is_admin' => $access === 'admin', 'requires_approval' => $access !== 'admin']);
})->with(['admin', 'member', 'approval']);

test('accept invite fails for wrong email', function () {
    $user = User::factory()->create([
        'email' => 'different@example.com',
    ]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.accept', $invite));

    $response->assertRedirect(route('app.workspaces.create'));
    $response->assertSessionHas('flash.bannerStyle', 'danger');

    // Invite should NOT be accepted
    $invite->refresh();
    expect($invite->accepted_at)->toBeNull();
});

test('accept invite handles already member of account', function () {
    $user = User::factory()->create([
        'email' => 'invitee@example.com',
        'account_id' => $this->account->id,
    ]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        ...membershipPivot('member'),
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.accept', $invite));

    // Social HQ: someone of the company joining another workspace has accepted an invite (roles audit R-7).
    $response->assertRedirect(route('app.calendar'));
    $response->assertSessionHas('flash.bannerStyle', 'success');

    // Invite should be marked as accepted
    $invite->refresh();
    expect($invite->accepted_at)->not->toBeNull();

    // Still attach missing workspace memberships for users already on the account.
    expect($this->workspace->members()->where('user_id', $user->id)->exists())->toBeTrue();
    expect($user->fresh()->current_workspace_id)->toBe($this->workspace->id);

    // An invite to where they already are changes nothing and says so.
    $again = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->actingAs($user->fresh())->post(route('app.invites.accept', $again))
        ->assertSessionHas('flash.bannerStyle', 'info');
});

test('accept invite rejects invites whose workspaces were deleted', function () {
    $user = User::factory()->create([
        'email' => 'invitee@example.com',
    ]);
    $personalAccountId = $user->account_id;

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->workspace->delete();

    $response = $this->actingAs($user)->post(route('app.invites.accept', $invite));

    // No current workspace → create (keeps flash; avoids EnsureHasWorkspace bounce).
    $response->assertRedirect(route('app.workspaces.create'));
    $response->assertSessionHas('flash.banner', __('settings.members.flash.invite_workspace_gone'));
    $response->assertSessionHas('flash.bannerStyle', 'danger');

    expect(Invite::find($invite->id))->toBeNull();
    expect($user->fresh()->account_id)->toBe($personalAccountId);
    expect($user->fresh()->isAccountOwner())->toBeTrue();
});

test('accept invite does not demote an existing workspace admin', function () {
    $user = User::factory()->create(['email' => 'invitee@example.com', 'account_id' => $this->account->id]);
    $this->workspace->members()->attach($user->id, membershipPivot('admin'));
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        ...membershipPivot('approval'),
    ]);

    $this->actingAs($user)->post(route('app.invites.accept', $invite));

    $pivot = $this->workspace->members()->where('user_id', $user->id)->first()->pivot;

    expect((bool) $pivot->is_admin)->toBeTrue()
        ->and((bool) $pivot->requires_approval)->toBeFalse()
        ->and($invite->fresh()->accepted_at)->not->toBeNull();
});

test('the accept page shows the invite access', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        ...membershipPivot('approval'),
    ]);

    $this->get(route('app.invites.show', $invite))
        ->assertInertia(fn ($page) => $page
            ->where('invite.access', ['is_admin' => false, 'requires_approval' => true])
            ->where('invite.role', null));
});

test('the accept page names the role the invite joins with', function () {
    $designer = Roles::builtIn($this->account->id, BuiltInRole::Designer);
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($designer),
    ]);

    $this->get(route('app.invites.show', $invite))
        ->assertInertia(fn ($page) => $page
            ->where('invite.role.id', $designer->id)
            ->where('invite.role.name', 'Designer'));
});

test('accepting an already accepted invite does not claim the workspace was deleted', function () {
    $user = User::factory()->create([
        'email' => 'invitee@example.com',
        'account_id' => $this->account->id,
        'current_workspace_id' => $this->workspace->id,
    ]);
    $this->workspace->members()->attach($user->id, membershipPivot('member'));

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
        'accepted_at' => now(),
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.accept', $invite));

    $response->assertRedirect(route('app.calendar'));
    $response->assertSessionHas('flash.banner', __('settings.members.flash.already_member'));
    $response->assertSessionHas('flash.bannerStyle', 'info');
});

test('invite redirect deletes a stranded non-owner', function () {
    [
        'member' => $member,
    ] = strandedMemberOnSharedAccount(
        owner: $this->owner,
        memberEmail: 'invitee@example.com',
    );

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->workspace->delete();

    $response = $this->actingAs($member)->post(route('app.invites.accept', $invite));

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('flash.banner', __('settings.members.flash.invite_workspace_gone'));

    expect(User::find($member->id))->toBeNull();
});

test('decline of a dead invite deletes a stranded non-owner', function () {
    [
        'member' => $member,
    ] = strandedMemberOnSharedAccount(
        owner: $this->owner,
        memberEmail: 'invitee@example.com',
    );

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->workspace->delete();

    $response = $this->actingAs($member)->post(route('app.invites.decline', $invite));

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('flash.banner', __('settings.members.flash.invite_workspace_gone'));

    expect(Invite::find($invite->id))->toBeNull();
    expect(User::find($member->id))->toBeNull();
});

test('decline invite requires authentication', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
    ]);

    $response = $this->post(route('app.invites.decline', $invite));

    $response->assertRedirect(route('login'));
});

test('decline invite deletes the invite', function () {
    $user = emptyAccountInvitee();

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.decline', $invite));

    $response->assertRedirect(route('app.workspaces.create'));
    $response->assertSessionHas('flash.bannerStyle', 'info');

    // Invite should be deleted
    expect(Invite::find($invite->id))->toBeNull();
});

test('decline invite fails for wrong email', function () {
    $user = User::factory()->create([
        'email' => 'different@example.com',
    ]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $response = $this->actingAs($user)->post(route('app.invites.decline', $invite));

    $response->assertRedirect(route('app.workspaces.create'));
    $response->assertSessionHas('flash.bannerStyle', 'danger');

    // Invite should NOT be deleted
    expect(Invite::find($invite->id))->not->toBeNull();
});

test('someone whose account holds a workspace is told on the invite page and can\'t accept', function () {
    $otherAccount = Account::factory()->create();
    $user = User::factory()->create(['email' => 'invitee@example.com', 'account_id' => $otherAccount->id]);
    $otherAccount->update(['owner_id' => $user->id]);
    $ownWorkspace = Workspace::factory()->create(['account_id' => $otherAccount->id, 'user_id' => $user->id]);
    $ownWorkspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $ownWorkspace->id]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->actingAs($user)->get(route('app.invites.show', $invite))
        ->assertInertia(fn ($page) => $page->where('otherAccount', true));

    $this->actingAs($user)->post(route('app.invites.accept', $invite))
        ->assertRedirect(route('app.invites.show', $invite))
        ->assertSessionHas('flash.banner', __('settings.members.flash.other_account'));

    expect($user->fresh()->account_id)->toBe($otherAccount->id)
        ->and($invite->fresh()->accepted_at)->toBeNull()
        ->and($this->workspace->members()->where('user_id', $user->id)->exists())->toBeFalse();
});

test('a member of another company declines an invite without leaving their company', function () {
    $otherAccount = Account::factory()->create();
    $otherOwner = User::factory()->create(['account_id' => $otherAccount->id]);
    $otherAccount->update(['owner_id' => $otherOwner->id]);
    $user = User::factory()->create(['email' => 'invitee@example.com', 'account_id' => $otherAccount->id]);

    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->actingAs($user)->post(route('app.invites.decline', $invite))
        ->assertRedirect(route('app.home'));

    expect(Invite::find($invite->id))->toBeNull()
        ->and(User::find($user->id)?->account_id)->toBe($otherAccount->id);
});

test('the invite page does not flag an empty account', function () {
    $user = emptyAccountInvitee();
    $invite = Invite::factory()->create([
        'account_id' => $this->account->id,
        'invited_by' => $this->owner->id,
        'email' => 'invitee@example.com',
        'workspaces' => [$this->workspace->id],
    ]);

    $this->actingAs($user)->get(route('app.invites.show', $invite))
        ->assertInertia(fn ($page) => $page->where('otherAccount', false));
});
