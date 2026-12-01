<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\ItemStatus;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefStage;
use Illuminate\Support\Facades\Mail;

/*
 * Roles audit 2026-12-01, R-17 (UX-5, UX-8, UX-9, RM-13): before someone's
 * role changes, they're removed or their role is deleted, the dialogs show the
 * work they hold in that workspace, read by one reader (MemberWork).
 */

beforeEach(function () {
    Mail::fake();

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->workspace->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();
    $this->plan = ContentPlan::factory()->create(['workspace_id' => $this->workspace->id]);
});

function memberWorkTestMember(Workspace $workspace, Role $role): User
{
    $member = workspaceMember($workspace, 'approval');
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

function memberWorkTestItem(ContentPlan $plan, ?User $owner, array $attributes = []): PlanItem
{
    return PlanItem::factory()->create([
        'plan_id' => $plan->id,
        'workspace_id' => $plan->workspace_id,
        'owner_id' => $owner?->id,
        'scheduled_on' => now()->startOfMonth()->addDays(20)->toDateString(),
        ...$attributes,
    ]);
}

test('the work a member holds here: open items they own, briefs assigned to them, posts waiting on them, their keys', function () {
    $rojan = memberWorkTestMember($this->workspace, $this->roles['manager']);
    $writer = memberWorkTestMember($this->workspace, $this->roles['editor']);
    $owned = memberWorkTestItem($this->plan, $rojan, ['title' => 'Winter blend launch']);
    memberWorkTestItem($this->plan, $rojan, ['status' => ItemStatus::Dropped]);
    memberWorkTestItem($this->plan, $rojan, ['scheduled_on' => now()->subMonthNoOverflow()->startOfMonth()->toDateString()]);
    memberWorkTestItem($this->plan, $writer);
    $briefItem = memberWorkTestItem($this->plan, null, ['title' => 'Barista tips reel']);
    Brief::factory()->create(['item_id' => $briefItem->id, 'workspace_id' => $this->workspace->id, 'assignee_id' => $rojan->id, 'stage' => BriefStage::InProgress]);
    Brief::factory()->create(['item_id' => memberWorkTestItem($this->plan, null)->id, 'workspace_id' => $this->workspace->id, 'assignee_id' => $rojan->id, 'stage' => BriefStage::Approved]);
    Post::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $rojan->id, 'status' => PostStatus::PendingApproval]);
    Post::factory()->count(2)->create(['workspace_id' => $this->workspace->id, 'user_id' => $writer->id, 'status' => PostStatus::PendingApproval]);
    passportToken($rojan, $this->workspace);

    $this->actingAs($this->owner)->getJson(route('socialhq.members.work', $rojan->id))
        ->assertOk()
        ->assertJson([
            'owned_items' => 1,
            'assigned_briefs' => 1,
            'requested_posts' => 1,
            'approvals' => 2,
            'api_keys' => 1,
            'other_workspaces' => 0,
            'items' => [['id' => $owned->id, 'title' => 'Winter blend launch', 'url' => route('socialhq.plan.items.show', $owned->id)]],
            'briefs' => [['title' => 'Barista tips reel', 'url' => route('socialhq.plan.items.show', $briefItem->id)]],
            'plan_url' => route('socialhq.plan.show'),
            'board_url' => route('socialhq.plan.production'),
        ]);

    // A writer who can't approve has nothing waiting for their approval.
    $this->actingAs($this->owner)->getJson(route('socialhq.members.work', $writer->id))
        ->assertJson(['owned_items' => 1, 'requested_posts' => 2, 'approvals' => 0]);
});

test('only someone who manages members reads a member’s work, and only of a member here', function () {
    $rojan = memberWorkTestMember($this->workspace, $this->roles['editor']);
    $viewer = memberWorkTestMember($this->workspace, $this->roles['viewer']);
    $outsider = User::factory()->create(['account_id' => $this->owner->account_id]);

    $this->actingAs($viewer)->getJson(route('socialhq.members.work', $rojan->id))->assertForbidden();
    $this->actingAs($this->owner)->getJson(route('socialhq.members.work', $outsider->id))->assertNotFound();
});

test('the delete-role dialog reads everyone with the role in every workspace, for the owner only', function () {
    $brandB = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Bakery']);
    $custom = Role::factory()->withPermissions([Permission::PostsCreate, Permission::PlanCopy, Permission::ApiKeysManage])
        ->create(['account_id' => $this->owner->account_id, 'name' => 'Calendar manager']);
    $nisha = memberWorkTestMember($this->workspace, $custom);
    $brandB->members()->attach($nisha->id, Roles::membershipColumns($custom));
    memberWorkTestItem($this->plan, $nisha);
    passportToken($nisha, $this->workspace);

    $this->actingAs($this->owner)->getJson(route('socialhq.roles.work', $custom->id))
        ->assertOk()
        ->assertJsonCount(2, 'people')
        ->assertJsonPath('api_keys', 1)
        ->assertJsonPath('people.0.id', $nisha->id)
        ->assertJsonPath('people.1.id', $nisha->id)
        ->assertJson(['people' => [
            ['workspace' => 'Himal Brew Bakery', 'work' => ['owned_items' => 0, 'api_keys' => 0, 'other_workspaces' => 1]],
            ['workspace' => 'Himal Brew Café', 'work' => ['owned_items' => 1, 'api_keys' => 1, 'other_workspaces' => 1]],
        ]]);

    $admin = memberWorkTestMember($this->workspace, $this->roles['admin']);
    $this->actingAs($admin)->getJson(route('socialhq.roles.work', $custom->id))->assertForbidden();
});
