<?php

declare(strict_types=1);

use App\Actions\Invite\AttachInviteWorkspaces;
use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Facades\DB;

/**
 * Roles audit 2026-12-01, BE-8: an invite without a role (written before
 * roles, or by code that only sets the flags) counts as the built-in role
 * its flags match, Admin or Editor, both for who may change or cancel it and
 * for what it joins with. SOCIALHQ_MEMBERS_ALWAYS_REVIEWED no longer decides
 * it (R-29).
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    // Manages members, but holds less than Admin.
    $this->lead = memberWithRole($this->workspace, [Permission::TeamManage, Permission::PostsCreate, Permission::Comment]);
});

function roleLessInvite(Workspace $workspace, bool $isAdmin, bool $requiresApproval = false): Invite
{
    $invite = Invite::factory()->create([
        'account_id' => $workspace->account_id,
        'invited_by' => $workspace->user_id,
        'workspaces' => [$workspace->id],
        'is_admin' => $isAdmin,
        'requires_approval' => $requiresApproval,
    ]);
    DB::table('invites')->where('id', $invite->id)->update(['shq_role_id' => null]);

    return $invite->fresh();
}

test('someone below Admin neither changes nor cancels a role-less invite flagged admin', function () {
    $invite = roleLessInvite($this->workspace, isAdmin: true);

    $this->actingAs($this->lead)
        ->put(route('app.invites.update', $invite), ['role_id' => $this->roles['viewer']->id])
        ->assertSessionHasErrors(['role_id' => __('socialhq_roles.errors.above_your_access')]);

    $this->actingAs($this->lead)
        ->delete(route('app.invites.destroy', $invite))
        ->assertSessionHasErrors(['invite' => __('socialhq_roles.errors.above_your_access')]);

    expect($invite->fresh())->not->toBeNull()
        ->and($invite->fresh()->is_admin)->toBeTrue();
});

test('the owner changes a role-less admin invite, and the log says it was Admin', function () {
    $invite = roleLessInvite($this->workspace, isAdmin: true);

    $this->actingAs($this->owner)
        ->put(route('app.invites.update', $invite), ['role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();

    expect($invite->fresh()->shq_role_id)->toBe($this->roles['viewer']->id);
});

test('a role-less invite joins with the role its flags match, whatever members_always_reviewed says', function (bool $isAdmin, bool $requiresApproval, string $expected) {
    config(['socialhq.approvals.members_always_reviewed' => false]);
    $invite = roleLessInvite($this->workspace, $isAdmin, $requiresApproval);
    $user = User::factory()->create(['account_id' => $this->workspace->account_id, 'email' => $invite->email]);

    AttachInviteWorkspaces::execute($user, $invite, collect([$this->workspace]));

    expect(DB::table('user_workspace')->where('user_id', $user->id)->value('shq_role_id'))->toBe($this->roles[$expected]->id);
})->with([
    'admin' => [true, false, 'admin'],
    'member who published directly before roles' => [false, false, 'editor'],
    'member who needed approval' => [false, true, 'editor'],
]);
