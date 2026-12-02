<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Roles audit 2026-12-01, R-9: disconnecting a channel deletes all its posts
 * and its Insights history, so it is its own switch, "Disconnect channels".
 * Admin holds it; Manager keeps connecting, reconnecting, posting times and
 * names without it.
 */
beforeEach(function () {
    Mail::fake();
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->owner->account);
    $this->channel = SocialAccount::factory()->facebook()->create(['workspace_id' => $this->workspace->id]);
    Post::factory()->forAccount($this->channel)->count(3)->create(['user_id' => $this->owner->id]);
});

test('a Manager manages channels but can’t disconnect one: its posts stay', function () {
    $manager = memberWithRole($this->workspace, 'manager');

    expect($manager->can('manageAccounts', $this->workspace))->toBeTrue()
        ->and($manager->can('disconnectAccounts', $this->workspace))->toBeFalse();

    $this->actingAs($manager)
        ->getJson(route('socialhq.channels.disconnect-impact.show', $this->channel))
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete(route('app.channels.disconnect', $this->channel))
        ->assertForbidden();

    expect($this->channel->fresh())->not->toBeNull()
        ->and(Post::query()->where('social_account_id', $this->channel->id)->count())->toBe(3);

    // Their settings page still opens; the frontend reads the switch from the shared permissions.
    $this->actingAs($manager)
        ->get(route('app.channels.settings', $this->channel))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.currentWorkspace.permissions', fn ($permissions): bool => ! collect($permissions)->contains(Permission::ChannelsDisconnect)
            && collect($permissions)->contains(Permission::ChannelsManage)));
});

test('an Admin disconnects a channel, and sees what it deletes first', function () {
    $admin = memberWithRole($this->workspace, 'admin');

    $this->actingAs($admin)
        ->getJson(route('socialhq.channels.disconnect-impact.show', $this->channel))
        ->assertOk();

    $this->actingAs($admin)
        ->delete(route('app.channels.disconnect', $this->channel))
        ->assertRedirect();

    expect($this->channel->fresh())->toBeNull()
        ->and(Post::query()->where('social_account_id', $this->channel->id)->count())->toBe(0);
});

test('a custom role disconnects only with both switches', function () {
    $both = memberWithRole($this->workspace, [Permission::ChannelsManage, Permission::ChannelsDisconnect]);
    $manageOnly = memberWithRole($this->workspace, [Permission::ChannelsManage]);

    expect($both->can('disconnectAccounts', $this->workspace))->toBeTrue()
        ->and($manageOnly->can('disconnectAccounts', $this->workspace))->toBeFalse()
        ->and(Permission::unmetNeeds([Permission::ChannelsDisconnect]))->toBe([['permission' => Permission::ChannelsDisconnect, 'needs' => Permission::ChannelsManage]]);
});

test('the upgrade gives the switch to Admin and to custom roles that manage channels, not to Manager', function () {
    $roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $keeper = Role::factory()->withPermissions([Permission::ChannelsManage, Permission::Comment])->create(['account_id' => $this->workspace->account_id, 'name' => 'Channel keeper']);
    $writer = Role::factory()->withPermissions([Permission::PostsCreate])->create(['account_id' => $this->workspace->account_id, 'name' => 'Writer']);
    $customApprover = Role::factory()->withPermissions([Permission::PlanApprove])->create(['account_id' => $this->workspace->account_id, 'name' => 'Sign-off']);
    $migration = require collect(glob(database_path('migrations/socialhq/*_add_approver_role_and_disconnect_channels.php')))->sole();

    // As before the upgrade: no Approver, nobody holds the new switch, and a custom role took the name.
    DB::table('shq_roles')->where('id', $roles['approver']->id)->delete();
    DB::table('shq_roles')->where('id', $customApprover->id)->update(['name' => 'Approver', 'normalized_name' => 'approver']);
    DB::table('shq_roles')->where('id', $roles['admin']->id)->update(['permissions' => json_encode(array_values(array_diff(Permission::all(), [Permission::ChannelsDisconnect])))]);
    $manager = $roles['manager']->grantedPermissions();

    $migration->up();

    $stored = fn (Role $role): array => json_decode((string) DB::table('shq_roles')->where('id', $role->id)->value('permissions'), true);
    $approver = Role::query()->forAccount($this->workspace->account_id)->where('key', 'approver')->sole();

    expect($stored($keeper))->toBe([Permission::Comment, Permission::ChannelsManage, Permission::ChannelsDisconnect])
        ->and($stored($writer))->toBe([Permission::PostsCreate])
        ->and($stored($roles['manager']))->toBe($manager)
        ->and($stored($roles['admin']))->toContain(Permission::ChannelsDisconnect)
        ->and($approver->grantedPermissions())->toBe([Permission::PostsApprove, Permission::PlanApprove, Permission::Comment])
        ->and($approver->position)->toBe(5)
        ->and($roles['viewer']->fresh()->position)->toBe(6)
        ->and($customApprover->fresh()->name)->toBe('Approver (custom)')
        ->and($customApprover->fresh()->grantedPermissions())->toBe([Permission::PlanApprove]);

    // Undoing it keeps everyone's access: the switch goes, an Approver in use stays as a custom role.
    $member = memberWithRole($this->workspace, $approver);
    $migration->down();

    expect($stored($keeper))->toBe([Permission::Comment, Permission::ChannelsManage])
        ->and($approver->fresh()->key)->toBeNull()
        ->and($approver->fresh()->grantedPermissions())->toBe([Permission::PostsApprove, Permission::PlanApprove, Permission::Comment])
        ->and(DB::table('user_workspace')->where('user_id', $member->id)->value('shq_role_id'))->toBe($approver->id);
});
