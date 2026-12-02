<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;

/*
 * Owner decision 2026-12-01 (roles security check): removing someone from
 * their last workspace of the company deletes their account, so only the
 * account owner or an Admin does it. Anyone else who manages members still
 * removes people who stay in another brand.
 */

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->otherBrand = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->workspace->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);

    // Two team leads: every permission but webhooks, so below Admin.
    $this->teamLead = Role::factory()->withPermissions(array_values(array_diff(Permission::all(), [Permission::WebhooksManage])))
        ->create(['account_id' => $this->workspace->account_id, 'name' => 'Team lead']);
    $this->lead = memberWithRole($this->workspace, $this->teamLead);
    $this->peer = memberWithRole($this->workspace, $this->teamLead, ['name' => 'Nisha Rai']);
});

test('a team lead can’t remove a peer whose only workspace this is: it would delete their account', function () {
    $this->actingAs($this->lead)
        ->getJson(route('socialhq.members.work', $this->peer->id))
        ->assertOk()
        ->assertJson(['deletes_account' => true, 'may_delete_account' => false]);

    $this->actingAs($this->lead)
        ->delete(route('app.members.remove', $this->peer->id))
        ->assertSessionHasErrors(['member' => __('socialhq_members.remove.deletes_account_admin_only', ['name' => 'Nisha Rai', 'workspace' => 'Himal Brew Café'])]);

    expect(User::query()->find($this->peer->id))->not->toBeNull()
        ->and($this->workspace->members()->whereKey($this->peer->id)->exists())->toBeTrue();
});

test('a team lead removes a peer who stays in another brand', function () {
    $this->otherBrand->members()->attach($this->peer->id, Roles::membershipColumns($this->roles['editor']));

    $this->actingAs($this->lead)
        ->getJson(route('socialhq.members.work', $this->peer->id))
        ->assertJson(['deletes_account' => false]);

    $this->actingAs($this->lead)
        ->delete(route('app.members.remove', $this->peer->id))
        ->assertSessionHasNoErrors();

    expect($this->workspace->members()->whereKey($this->peer->id)->exists())->toBeFalse()
        ->and(User::query()->find($this->peer->id))->not->toBeNull();
});

test('an Admin and the owner remove someone from their last workspace, which deletes their account', function () {
    $admin = memberWithRole($this->workspace, 'admin');

    $this->actingAs($admin)
        ->getJson(route('socialhq.members.work', $this->peer->id))
        ->assertJson(['deletes_account' => true, 'may_delete_account' => true]);

    $this->actingAs($admin)
        ->delete(route('app.members.remove', $this->peer->id))
        ->assertSessionHasNoErrors();

    expect(User::query()->find($this->peer->id))->toBeNull();

    $this->actingAs($this->owner)
        ->delete(route('app.members.remove', $this->lead->id))
        ->assertSessionHasNoErrors();

    expect(User::query()->find($this->lead->id))->toBeNull();
});
