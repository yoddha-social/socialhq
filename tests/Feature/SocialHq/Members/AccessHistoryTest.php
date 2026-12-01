<?php

declare(strict_types=1);

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessEvent;
use App\SocialHq\Access\AccessEventAction;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Notices\Notice;
use App\SocialHq\Notices\NoticeKind;
use App\SocialHq\Notices\NoticePresenter;
use Database\Factories\AccountFactory;
use Illuminate\Support\Facades\Mail;

/*
 * Roles audit 2026-12-01, R-27 (OP-7) and the role-change notice of R-13: the
 * access history records joins by invite, cancelled, resent and expired
 * invites and the keys a role change pauses, with the actor's name kept; a
 * person whose access changes gets a notice in the bell.
 */

beforeEach(function () {
    Mail::fake();

    $this->owner = User::factory()->create(['name' => 'Sita Sharma']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->other = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Bakery']);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);

    foreach ([$this->workspace, $this->other] as $brand) {
        $brand->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    }

    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();
});

function accessHistoryMember(Workspace $workspace, Role $role, array $attributes = []): User
{
    $member = workspaceMember($workspace, 'approval', $attributes);
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

function accessHistoryEntry(AccessEventAction $action): AccessEvent
{
    return AccessEvent::query()->where('action', $action)->latest('id')->firstOrFail();
}

test('someone joining by invite is recorded, by them', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->owner->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'pat@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);
    // An empty account of their own, which moves into the company on accepting.
    $pat = AccountFactory::withoutCompany(fn (): User => User::factory()->create(['email' => 'pat@company.test', 'name' => 'Pat Rai']));

    $this->actingAs($pat)->post(route('app.invites.accept', $invite))->assertRedirect();

    expect(accessHistoryEntry(AccessEventAction::InviteAccepted))
        ->workspace_id->toBe($this->workspace->id)
        ->member_id->toBe($pat->id)
        ->role_id->toBe($this->roles['editor']->id)
        ->actor_id->toBe($pat->id)
        ->actor_name->toBe('Pat Rai')
        ->data->toMatchArray(['email' => 'pat@company.test', 'role' => 'Editor']);
});

test('a cancelled invite is recorded', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->owner->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'pat@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['viewer']),
    ]);

    $this->actingAs($this->owner)->delete(route('app.invites.destroy', $invite))->assertSessionHasNoErrors();

    expect(accessHistoryEntry(AccessEventAction::InviteCancelled))
        ->workspace_id->toBe($this->workspace->id)
        ->actor_name->toBe('Sita Sharma')
        ->data->toBe(['email' => 'pat@company.test', 'role' => 'Viewer']);
});

test('an expired invite is recorded once, with no actor', function () {
    Invite::factory()->expired()->create([
        'account_id' => $this->owner->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'late@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);
    Invite::factory()->create(['account_id' => $this->owner->account_id, 'email' => 'fresh@company.test', 'workspaces' => [$this->workspace->id]]);

    $this->artisan('socialhq:invites:expired')->assertSuccessful();
    $this->artisan('socialhq:invites:expired')->assertSuccessful();

    $entry = AccessEvent::query()->where('action', AccessEventAction::InviteExpired)->sole();

    expect($entry->actor_id)->toBeNull()
        ->and($entry->actor_name)->toBeNull()
        ->and($entry->workspace_id)->toBe($this->workspace->id)
        ->and($entry->data)->toMatchArray(['email' => 'late@company.test', 'role' => 'Editor']);
});

test('the actor’s name stays after the actor is deleted', function () {
    $lead = accessHistoryMember($this->workspace, Role::factory()->withPermissions([Permission::TeamManage, Permission::Comment])->create(['account_id' => $this->owner->account_id]), ['name' => 'Ram Lead']);
    $viewer = accessHistoryMember($this->workspace, $this->roles['viewer']);
    // They stay in another brand: removing someone from their last one is the owner's or an Admin's.
    Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id])
        ->members()->attach($viewer->id, Roles::membershipColumns($this->roles['viewer']));
    $this->actingAs($lead)->delete(route('app.members.remove', $viewer))->assertSessionHasNoErrors();

    $lead->delete();

    expect(accessHistoryEntry(AccessEventAction::MemberRemoved))
        ->actor_id->toBeNull()
        ->actor_name->toBe('Ram Lead');
});

test('deleting a role records the keys its people lose with the move, and tells them their new role', function () {
    $custom = Role::factory()->withPermissions([Permission::PostsCreate, Permission::ApiKeysManage])->create(['account_id' => $this->owner->account_id, 'name' => 'Integrator']);
    $nisha = accessHistoryMember($this->workspace, $custom);
    passportToken($nisha, $this->workspace);

    $this->actingAs($this->owner)
        ->delete(route('socialhq.roles.destroy', $custom), ['move_to' => $this->roles['editor']->id])
        ->assertSessionHasNoErrors();

    expect(accessHistoryEntry(AccessEventAction::RoleDeleted)->data)->toMatchArray(['moved' => 1, 'api_keys' => ['paused' => 1]])
        ->and(Notice::query()->where('user_id', $nisha->id)->sole())
        ->kind->toBe(NoticeKind::RoleChanged)
        ->data->toMatchArray(['workspace' => 'Himal Brew Café', 'role' => 'Editor']);
});

test('a role change tells the person in the bell, naming the workspace and who changed it', function () {
    $rojan = accessHistoryMember($this->workspace, $this->roles['editor']);

    $this->actingAs($this->owner)
        ->put(route('app.members.update', $rojan), ['role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();
    // The same role again changes nothing and tells nobody.
    $this->actingAs($this->owner)
        ->put(route('app.members.update', $rojan), ['role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();

    $notice = Notice::query()->where('user_id', $rojan->id)->sole();
    $shown = NoticePresenter::list(collect([$notice]))[0];

    expect($notice->kind)->toBe(NoticeKind::RoleChanged)
        ->and($notice->workspace_id)->toBe($this->workspace->id)
        ->and($shown['title'])->toBe('Your role in Himal Brew Café is now Viewer')
        ->and($shown['body'])->toBe('Sita Sharma changed it.')
        ->and($shown['actions'])->toBe([]);
});

test('someone removed from one workspace hears it in the workspace they’re left with', function () {
    $rojan = accessHistoryMember($this->workspace, $this->roles['editor']);
    $this->other->members()->attach($rojan->id, Roles::membershipColumns($this->roles['viewer']));

    $this->actingAs($this->owner)->delete(route('app.members.remove', $rojan))->assertSessionHasNoErrors();

    $notice = Notice::query()->where('user_id', $rojan->id)->sole();

    expect($notice->kind)->toBe(NoticeKind::WorkspaceRemoved)
        ->and($notice->workspace_id)->toBe($this->other->id)
        ->and(NoticePresenter::list(collect([$notice]))[0]['title'])->toBe('You were removed from Himal Brew Café');
});

test('someone removed from their last workspace is deleted with it and hears nothing', function () {
    $rojan = accessHistoryMember($this->workspace, $this->roles['editor']);

    $this->actingAs($this->owner)->delete(route('app.members.remove', $rojan))->assertSessionHasNoErrors();

    expect(User::query()->whereKey($rojan->id)->exists())->toBeFalse()
        ->and(Notice::query()->count())->toBe(0);
});
