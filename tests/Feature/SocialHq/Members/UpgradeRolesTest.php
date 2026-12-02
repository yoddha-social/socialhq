<?php

declare(strict_types=1);

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessEvent;
use App\SocialHq\Access\AccessEventAction;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * Roles audit 2026-12-01, R-25 (OP-4): members who weren't admins become
 * Editor at the upgrade, as before; now each membership and pending invite
 * gets a "role given by the upgrade" entry, and the owner sees who got which
 * role once on Settings › Members, until they close it.
 */

beforeEach(function () {
    Mail::fake();

    $this->migration = require collect(glob(database_path('migrations/socialhq/*_record_upgrade_roles_in_shq_access_events.php')))->sole();

    $this->owner = User::factory()->create(['name' => 'Sita Sharma']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->workspace->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();

    // As the roles migration leaves them: an admin, and a member who became Editor.
    $this->admin = workspaceMember($this->workspace, 'admin', ['name' => 'Asha Admin']);
    DB::table('user_workspace')->where('user_id', $this->admin->id)->update(Roles::membershipColumns($this->roles['admin']));
    $this->writer = workspaceMember($this->workspace, 'approval', ['name' => 'Rojan Karki']);
    DB::table('user_workspace')->where('user_id', $this->writer->id)->update(Roles::membershipColumns($this->roles['editor']));
    $this->invite = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'new@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);
});

test('the upgrade records the role it gave every membership and pending invite, the owner’s left out, once', function () {
    $this->migration->up();
    $this->migration->up();

    $entries = AccessEvent::query()->where('action', AccessEventAction::UpgradeRoleGiven)->orderBy('id')->get();

    expect($entries)->toHaveCount(3)
        ->and($entries->pluck('member_id')->filter()->sort()->values()->all())->toBe(collect([$this->admin->id, $this->writer->id])->sort()->values()->all())
        ->and($entries->every(fn (AccessEvent $entry): bool => $entry->actor_id === null && $entry->workspace_id === $this->workspace->id))->toBeTrue()
        ->and($entries->firstWhere('member_id', $this->writer->id)->data)->toBe([
            'member' => ['name' => 'Rojan Karki', 'email' => $this->writer->email],
            'role' => 'Editor',
            'role_key' => 'editor',
        ])
        ->and($entries->firstWhere('member_id', null)->data)->toBe(['email' => 'new@company.test', 'role' => 'Editor', 'role_key' => 'editor']);
});

test('the owner sees who got which role once, and closing it records that', function () {
    $this->migration->up();

    $this->actingAs($this->owner)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page
            ->where('upgradeRoles.total', 3)
            ->where('upgradeRoles.entries', fn ($entries) => collect($entries)->contains(fn (array $entry): bool => $entry === [
                'name' => 'Rojan Karki',
                'email' => $this->writer->email,
                'invite' => false,
                'role' => 'Editor',
                'workspace' => 'Himal Brew Café',
            ]) && collect($entries)->contains(fn (array $entry): bool => $entry['invite'] === true && $entry['email'] === 'new@company.test')));

    // An admin who isn't the owner never sees it, and can't close it.
    $this->actingAs($this->admin)->get(route('app.members'))->assertInertia(fn ($page) => $page->where('upgradeRoles', null));
    $this->actingAs($this->admin)->delete(route('socialhq.members.upgrade-roles.destroy'))->assertForbidden();

    $this->actingAs($this->owner)->delete(route('socialhq.members.upgrade-roles.destroy'))->assertRedirect();

    expect(AccessEvent::query()->where('action', AccessEventAction::UpgradeRolesReviewed)->sole()->actor_id)->toBe($this->owner->id);
    $this->actingAs($this->owner)->get(route('app.members'))->assertInertia(fn ($page) => $page->where('upgradeRoles', null));
});

test('a company that never had the upgrade sees no list', function () {
    $this->actingAs($this->owner)->get(route('app.members'))->assertInertia(fn ($page) => $page->where('upgradeRoles', null));
});
