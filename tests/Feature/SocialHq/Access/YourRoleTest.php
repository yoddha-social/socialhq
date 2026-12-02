<?php

declare(strict_types=1);

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefStage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Roles audit 2026-12-01, R-13 to R-17: people see their own role and who
 * changes it, a role's sentence is true or generated, a refusal gives the
 * right reason and names the owner, and the board marks work held by
 * someone who can't do it.
 */

beforeEach(function () {
    $this->owner = User::factory()->create(['name' => 'Sita Maharjan']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->plan = ContentPlan::factory()->create(['workspace_id' => $this->workspace->id]);
});

function yourRoleMember(Workspace $workspace, Role $role, string $name = 'Kiran Lama'): User
{
    $member = workspaceMember($workspace, 'approval', ['name' => $name]);
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

test('every page shares the member\'s role with what it does, and the owner\'s name', function () {
    $designer = yourRoleMember($this->workspace, $this->roles['designer']);

    $this->actingAs($designer)
        ->get(route('socialhq.plan.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.currentWorkspace.role.name', 'Designer')
            ->where('auth.currentWorkspace.role.description', __('socialhq_roles.built_in.designer'))
            ->where('auth.currentWorkspace.role.built_in', true)
            ->where('auth.currentWorkspace.role.changed', false)
            ->where('auth.account.owner.name', 'Sita Maharjan'));
});

test('a built-in role the owner changed loses its fixed sentence everywhere it is shown', function () {
    $viewer = $this->roles['viewer'];
    $viewer->forceFill(['permissions' => [Permission::PostsCreate, Permission::Comment]])->save();
    $member = yourRoleMember($this->workspace, $viewer->fresh());

    $this->actingAs($member)
        ->get(route('socialhq.plan.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.currentWorkspace.role.name', 'Viewer')
            ->where('auth.currentWorkspace.role.description', null)
            ->where('auth.currentWorkspace.role.changed', true));

    $this->actingAs($this->owner)
        ->get(route('socialhq.roles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('roles', fn ($roles): bool => collect($roles)->firstWhere('key', 'viewer')['description'] === null
                && collect($roles)->firstWhere('key', 'viewer')['changed'] === true
                && collect($roles)->firstWhere('key', 'editor')['description'] === __('socialhq_roles.built_in.editor')));
});

test('the invite page says what the invited role does', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'workspaces' => [$this->workspace->id],
        'shq_role_id' => $this->roles['designer']->id,
    ]);

    $this->get(route('app.invites.show', $invite))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/AcceptInvite')
            ->where('invite.role.name', 'Designer')
            ->where('invite.role.description', __('socialhq_roles.built_in.designer'))
            ->where('invite.role.permissions', BuiltInRole::Designer->defaultPermissions()));
});

test('copy refused because of the role says so and names the owner, even on the person\'s own item', function () {
    $viewer = yourRoleMember($this->workspace, $this->roles['viewer']);
    $item = PlanItem::factory()->create(['plan_id' => $this->plan->id, 'owner_id' => $viewer->id]);

    $this->actingAs($viewer)
        ->postJson(route('socialhq.plan.items.versions.store', $item->id), ['caption' => 'Fresh momos.'])
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_roles.denied.plan.copy', [
            'who' => __('socialhq_roles.denied.who', ['owner' => 'Sita Maharjan']),
        ])]);
});

test('copy refused on someone else\'s item says the item isn\'t assigned to them', function () {
    $editor = yourRoleMember($this->workspace, $this->roles['editor'], 'Rojan Karki');
    $item = PlanItem::factory()->create(['plan_id' => $this->plan->id, 'owner_id' => $this->owner->id]);

    $this->actingAs($editor)
        ->postJson(route('socialhq.plan.items.versions.store', $item->id), ['caption' => 'Fresh momos.'])
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_roles.denied.plan.copy_not_assigned')]);
});

test('a brief refused because of the role, or because it isn\'t theirs, says which', function () {
    $designer = yourRoleMember($this->workspace, $this->roles['designer'], 'Bikash Rai');
    $editor = yourRoleMember($this->workspace, $this->roles['editor'], 'Rojan Karki');
    $item = PlanItem::factory()->create(['plan_id' => $this->plan->id]);
    $brief = Brief::factory()->for($item, 'item')->create(['stage' => BriefStage::Todo]);

    $this->actingAs($designer)
        ->putJson(route('socialhq.plan.items.brief.update', $item->id), ['direction' => 'Warm light.'])
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_roles.denied.plan.creative_not_assigned')]);

    $brief->update(['assignee_id' => $editor->id]);

    $this->actingAs($editor)
        ->putJson(route('socialhq.plan.board.move', $brief->id), ['stage' => 'in_progress', 'ordered_ids' => [$brief->id]])
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_roles.denied.plan.creative', [
            'who' => __('socialhq_roles.denied.who', ['owner' => 'Sita Maharjan']),
        ])]);
});

test('a refused action without a message of its own names the account owner', function () {
    $viewer = yourRoleMember($this->workspace, $this->roles['viewer']);

    $this->actingAs($viewer)
        ->from(route('app.labels.index'))
        ->withHeaders(['X-Inertia' => 'true'])
        ->post(route('app.labels.store'), ['name' => 'Festival', 'color' => '#ff0000'])
        ->assertSessionHasErrors(['access' => __('socialhq_roles.denied.action', [
            'who' => __('socialhq_roles.denied.who', ['owner' => 'Sita Maharjan']),
        ])]);
});

test('the board marks work assigned to someone who left the brand or can\'t work on creatives', function () {
    $designer = yourRoleMember($this->workspace, $this->roles['designer'], 'Bikash Rai');
    $viewer = yourRoleMember($this->workspace, $this->roles['viewer'], 'Kiran Lama');
    $gone = yourRoleMember($this->workspace, $this->roles['designer'], 'Nisha Rai');
    $this->workspace->members()->detach($gone->id);

    $working = Brief::factory()->for(PlanItem::factory()->create(['plan_id' => $this->plan->id]), 'item')->create(['assignee_id' => $designer->id]);
    $cantWork = Brief::factory()->for(PlanItem::factory()->create(['plan_id' => $this->plan->id]), 'item')->create(['assignee_id' => $viewer->id]);
    $left = Brief::factory()->for(PlanItem::factory()->create(['plan_id' => $this->plan->id]), 'item')->create(['assignee_id' => $gone->id]);
    $unassigned = Brief::factory()->for(PlanItem::factory()->create(['plan_id' => $this->plan->id]), 'item')->create(['assignee_id' => null]);

    $this->actingAs($this->owner)
        ->get(route('socialhq.plan.production'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cards', function ($cards) use ($working, $cantWork, $left, $unassigned): bool {
                $stranded = collect($cards)->pluck('assignee_stranded', 'id');

                return $stranded[$working->id] === false
                    && $stranded[$cantWork->id] === true
                    && $stranded[$left->id] === true
                    && $stranded[$unassigned->id] === false;
            }));
});

test('the item page marks its brief when the assignee left or can\'t work on creatives, as the board does', function () {
    $designer = yourRoleMember($this->workspace, $this->roles['designer'], 'Bikash Rai');
    $viewer = yourRoleMember($this->workspace, $this->roles['viewer'], 'Kiran Lama');
    $gone = yourRoleMember($this->workspace, $this->roles['designer'], 'Nisha Rai');
    $this->workspace->members()->detach($gone->id);

    $stranded = function (?User $assignee): bool {
        $brief = Brief::factory()->for(PlanItem::factory()->create(['plan_id' => $this->plan->id]), 'item')->create(['assignee_id' => $assignee?->id]);
        $flag = null;

        $this->actingAs($this->owner)
            ->get(route('socialhq.plan.items.show', $brief->item_id))
            ->assertInertia(function (Assert $page) use (&$flag) {
                $flag = $page->toArray()['props']['brief']['assignee_stranded'];
            });

        return $flag;
    };

    expect($stranded($designer))->toBeFalse()
        ->and($stranded($viewer))->toBeTrue()
        ->and($stranded($gone))->toBeTrue()
        ->and($stranded(null))->toBeFalse();
});

test('the "you don\'t have access" page gets the owner\'s name to show', function () {
    $viewer = yourRoleMember($this->workspace, $this->roles['viewer']);

    $this->actingAs($viewer)
        ->get(route('socialhq.roles.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('socialhq/Error')
            ->where('status', 403)
            ->where('auth.account.owner.name', 'Sita Maharjan'));
});
