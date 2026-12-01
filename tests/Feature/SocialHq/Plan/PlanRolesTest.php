<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\CreatePostNoteTool;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Inbox\WaitingForYou;
use App\SocialHq\Mcp\Tools\Plan\SavePlanItemCopyTool;
use App\SocialHq\Mcp\Tools\Plan\SubmitPlanItemCopyTool;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\CopyStatus;
use App\SocialHq\Plan\ItemPosts;
use App\SocialHq\Plan\ItemStatus;
use App\SocialHq\Plan\ItemVersion;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Plan\PlanStatus;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefStage;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Roles audit 2026-12-01, R-6 (planning slice): the planning switches
 * through the pages and the assistant, with real roles. "Write copy" covers
 * the items you own, "Work on creatives" the briefs assigned to you, "Manage
 * the plan" widens both to every item without granting them, and a role
 * without "Comment" is refused. Also R-4 (a post links to an item only when
 * its "Create post" would) and BE-6, BE-7, BE-9.
 */
beforeEach(function () {
    Queue::fake();
    Storage::fake();
    $this->owner = User::factory()->create(['timezone' => 'UTC']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn, 'timezone' => 'UTC']);
    $this->month = CarbonImmutable::now('UTC')->addMonthNoOverflow()->startOfMonth();
    $this->plan = ContentPlan::factory()->create(['workspace_id' => $this->workspace->id, 'month' => $this->month->toDateString()]);

    $this->editor = memberWithRole($this->workspace, 'editor');
    $this->otherEditor = memberWithRole($this->workspace, 'editor');
    $this->designer = memberWithRole($this->workspace, 'designer');
    $this->manager = memberWithRole($this->workspace, 'manager');

    $this->mine = PlanItem::factory()->for($this->plan, 'plan')->create(['owner_id' => $this->editor->id, 'social_account_id' => $this->channel->id, 'content_type' => ContentType::LinkedInPost]);
    $this->theirs = PlanItem::factory()->for($this->plan, 'plan')->create(['owner_id' => $this->otherEditor->id, 'social_account_id' => $this->channel->id, 'content_type' => ContentType::LinkedInPost]);
    $this->unassigned = PlanItem::factory()->for($this->plan, 'plan')->create(['owner_id' => null, 'social_account_id' => $this->channel->id, 'content_type' => ContentType::LinkedInPost]);
});

function planRolesLatestVersion(PlanItem $item): int
{
    return (int) ItemVersion::query()->where('item_id', $item->id)->orderByDesc('number')->value('id');
}

function planRolesCopy(string $caption = 'Dashain is here. Fresh momos, delivered.'): array
{
    return ['caption' => $caption, 'hashtags' => '#dashain', 'script' => null, 'notes' => null];
}

test('an Editor writes and sends for review the copy of the items they own, and no other', function () {
    $this->actingAs($this->editor)
        ->post(route('socialhq.plan.items.versions.store', $this->mine->id), planRolesCopy())
        ->assertSessionHasNoErrors();

    $this->actingAs($this->editor)
        ->post(route('socialhq.plan.items.copy.submit', $this->mine->id))
        ->assertSessionHasNoErrors();

    foreach ([$this->theirs, $this->unassigned] as $item) {
        $this->actingAs($this->editor)
            ->postJson(route('socialhq.plan.items.versions.store', $item->id), planRolesCopy())
            ->assertForbidden()
            ->assertJson(['message' => __('socialhq_roles.denied.plan.copy_not_assigned')]);

        $this->actingAs($this->editor)
            ->post(route('socialhq.plan.items.copy.submit', $item->id))
            ->assertForbidden();
    }

    expect($this->mine->fresh()->copy_status)->toBe(CopyStatus::InReview)
        ->and(ItemVersion::query()->where('item_id', $this->theirs->id)->exists())->toBeFalse();
});

test('the assistant gives an Editor the same answer on copy as the page', function () {
    TryPostServer::actingAs($this->editor)->tool(SavePlanItemCopyTool::class, ['item_id' => $this->mine->id, 'caption' => 'Momos for Dashain'])
        ->assertHasNoErrors();
    TryPostServer::actingAs($this->editor)->tool(SubmitPlanItemCopyTool::class, ['item_id' => $this->mine->id])
        ->assertHasNoErrors();

    TryPostServer::actingAs($this->editor)->tool(SavePlanItemCopyTool::class, ['item_id' => $this->theirs->id, 'caption' => 'Not mine'])
        ->assertHasErrors([__('socialhq_roles.denied.plan.copy_not_assigned')]);
    TryPostServer::actingAs($this->editor)->tool(SubmitPlanItemCopyTool::class, ['item_id' => $this->theirs->id])
        ->assertHasErrors([__('socialhq_roles.denied.plan.copy_not_assigned')]);

    expect(ItemVersion::query()->where('item_id', $this->theirs->id)->exists())->toBeFalse();
});

test('“Manage the plan” widens copy to every item, but doesn’t grant it', function () {
    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.items.versions.store', $this->theirs->id), planRolesCopy())
        ->assertSessionHasNoErrors();
    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.items.versions.store', $this->unassigned->id), planRolesCopy())
        ->assertSessionHasNoErrors();

    $plannerOnly = memberWithRole($this->workspace, [Permission::PlanManage, Permission::Comment]);

    $this->actingAs($plannerOnly)
        ->post(route('socialhq.plan.items.versions.store', $this->theirs->id), planRolesCopy())
        ->assertForbidden();

    // What it does grant: changing the plan, which the Editor can't.
    $this->actingAs($plannerOnly)
        ->post(route('socialhq.plan.items.drop', $this->unassigned->id))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->editor)
        ->post(route('socialhq.plan.items.drop', $this->theirs->id))
        ->assertForbidden();
});

test('a Designer works on the briefs assigned to them, and no other', function () {
    $assigned = Brief::factory()->for($this->mine, 'item')->create(['assignee_id' => $this->designer->id, 'stage' => BriefStage::Todo]);
    $other = Brief::factory()->for($this->theirs, 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Todo]);

    $this->actingAs($this->designer)
        ->put(route('socialhq.plan.items.brief.update', $this->mine->id), ['kind' => 'graphic', 'direction' => 'Warm light, steam.', 'assignee_id' => $this->designer->id])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.items.brief.update', $this->theirs->id), ['kind' => 'graphic', 'direction' => 'Not mine'])
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_roles.denied.plan.creative_not_assigned')]);

    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.board.move', $assigned->id), ['stage' => 'in_progress', 'ordered_ids' => [$assigned->id]])
        ->assertOk();
    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.board.move', $other->id), ['stage' => 'in_progress', 'ordered_ids' => [$other->id]])
        ->assertForbidden();

    expect($assigned->fresh()->stage)->toBe(BriefStage::InProgress)
        ->and($other->fresh()->stage)->toBe(BriefStage::Todo)
        ->and($other->fresh()->direction)->not->toBe('Not mine');

    // "Manage the plan" (with "Work on creatives") reaches every brief.
    $this->actingAs($this->manager)
        ->putJson(route('socialhq.plan.board.move', $other->id), ['stage' => 'in_progress', 'ordered_ids' => [$other->id]])
        ->assertOk();
});

test('reordering a column follows the same per-card rule as moving a card (BE-7)', function () {
    $first = Brief::factory()->for($this->mine, 'item')->create(['assignee_id' => $this->designer->id, 'stage' => BriefStage::Todo, 'position' => 0]);
    $unassigned = Brief::factory()->for($this->theirs, 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Todo, 'position' => 1]);
    $approved = Brief::factory()->for($this->unassigned, 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Approved, 'position' => 0]);
    $approvedToo = Brief::factory()->for(PlanItem::factory()->for($this->plan, 'plan')->create(), 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Approved, 'position' => 1]);
    $planApprover = memberWithRole($this->workspace, [Permission::PlanApprove]);

    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.board.move', $unassigned->id), ['stage' => 'todo', 'ordered_ids' => [$unassigned->id, $first->id]])
        ->assertForbidden();
    $this->actingAs($planApprover)
        ->putJson(route('socialhq.plan.board.move', $approvedToo->id), ['stage' => 'approved', 'ordered_ids' => [$approvedToo->id, $approved->id]])
        ->assertForbidden();

    expect($unassigned->fresh()->position)->toBe(1)
        ->and($approvedToo->fresh()->position)->toBe(1);

    // Their own card they reorder.
    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.board.move', $first->id), ['stage' => 'todo', 'ordered_ids' => [$unassigned->id, $first->id]])
        ->assertOk();

    expect($first->fresh()->position)->toBe(1);
});

test('moving their own card, a Designer places only that card: the others keep their order', function () {
    $mine = Brief::factory()->for($this->mine, 'item')->create(['assignee_id' => $this->designer->id, 'stage' => BriefStage::Todo, 'position' => 0]);
    $theirs1 = Brief::factory()->for($this->theirs, 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Todo, 'position' => 1]);
    $theirs2 = Brief::factory()->for($this->unassigned, 'item')->create(['assignee_id' => null, 'stage' => BriefStage::Todo, 'position' => 2]);
    $todo = fn (): array => Brief::query()->where('stage', BriefStage::Todo)->orderBy('position')->orderBy('id')->pluck('id')->all();

    // The list also swaps two cards that aren't theirs: only their own card moves.
    $this->actingAs($this->designer)
        ->putJson(route('socialhq.plan.board.move', $mine->id), ['stage' => 'todo', 'ordered_ids' => [$theirs2->id, $mine->id, $theirs1->id]])
        ->assertOk();

    expect($todo())->toBe([$theirs1->id, $theirs2->id, $mine->id])
        ->and($theirs1->fresh()->position)->toBeLessThan($theirs2->fresh()->position);

    // Someone who manages the plan orders the whole column.
    $this->actingAs($this->manager)
        ->putJson(route('socialhq.plan.board.move', $mine->id), ['stage' => 'todo', 'ordered_ids' => [$theirs2->id, $mine->id, $theirs1->id]])
        ->assertOk();

    expect($todo())->toBe([$theirs2->id, $mine->id, $theirs1->id]);
});

test('nobody approves copy they wrote, unless they are the owner or an Admin (owner decision 2026-12-01)', function () {
    $this->actingAs($this->manager)->post(route('socialhq.plan.items.versions.store', $this->theirs->id), planRolesCopy())->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('socialhq.plan.items.copy.submit', $this->theirs->id))->assertSessionHasNoErrors();

    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.items.copy.approve', $this->theirs->id), ['version_id' => planRolesLatestVersion($this->theirs)])
        ->assertSessionHasErrors(['copy' => __('socialhq_roles.denied.plan.approve_own')]);

    expect($this->theirs->fresh()->copy_status)->toBe(CopyStatus::InReview);

    // "Waiting for you" lists it for other approvers only.
    $approver = memberWithRole($this->workspace, 'approver');
    expect(WaitingForYou::sections($this->manager, $this->workspace)['copy'])->toBe([])
        ->and(WaitingForYou::sections($approver, $this->workspace)['copy'])->toHaveCount(1);

    // Someone else approves it; the owner and Admins may approve their own.
    $this->actingAs($approver)
        ->post(route('socialhq.plan.items.copy.approve', $this->theirs->id), ['version_id' => planRolesLatestVersion($this->theirs)])
        ->assertSessionHasNoErrors();

    expect($this->theirs->fresh()->copy_status)->toBe(CopyStatus::Approved);

    $admin = memberWithRole($this->workspace, 'admin');
    $this->actingAs($admin)->post(route('socialhq.plan.items.versions.store', $this->unassigned->id), planRolesCopy())->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('socialhq.plan.items.copy.submit', $this->unassigned->id))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('socialhq.plan.items.copy.approve', $this->unassigned->id), ['version_id' => planRolesLatestVersion($this->unassigned)])->assertSessionHasNoErrors();

    expect($this->unassigned->fresh()->copy_status)->toBe(CopyStatus::Approved);
});

test('nobody approves a creative round with their own files, unless they are the owner or an Admin', function () {
    $brief = Brief::factory()->for($this->theirs, 'item')->create(['assignee_id' => $this->manager->id, 'stage' => BriefStage::Todo]);
    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.items.brief.files.store', $this->theirs->id), ['file' => UploadedFile::fake()->image('draft.png', 200, 250)])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('socialhq.plan.items.brief.submit', $this->theirs->id))->assertSessionHasNoErrors();

    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.items.brief.approve', $this->theirs->id), ['round' => 1])
        ->assertSessionHasErrors(['creative' => __('socialhq_roles.denied.plan.approve_own')]);
    // Nor through the board.
    $this->actingAs($this->manager)
        ->putJson(route('socialhq.plan.board.move', $brief->id), ['stage' => 'approved', 'ordered_ids' => [$brief->id], 'round' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['creative' => __('socialhq_roles.denied.plan.approve_own')]);

    expect($brief->fresh()->stage)->toBe(BriefStage::InReview);

    $this->actingAs(memberWithRole($this->workspace, 'approver'))
        ->post(route('socialhq.plan.items.brief.approve', $this->theirs->id), ['round' => 1])
        ->assertSessionHasNoErrors();

    expect($brief->fresh()->stage)->toBe(BriefStage::Approved);
});

test('nobody approves a plan they sent for review, or one nobody sent, unless they are the owner or an Admin', function () {
    $this->theirs->update(['status' => ItemStatus::Planned]);
    $month = $this->month->format('Y-m');

    // Approving a draft would send and approve it at once.
    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.approve', $month))
        ->assertSessionHasErrors(['plan' => __('socialhq_roles.denied.plan.approve_own')]);

    $this->actingAs($this->manager)->post(route('socialhq.plan.submit', $month))->assertSessionHasNoErrors();
    $this->actingAs($this->manager)
        ->post(route('socialhq.plan.approve', $month))
        ->assertSessionHasErrors(['plan' => __('socialhq_roles.denied.plan.approve_own')]);

    expect($this->plan->fresh()->status)->toBe(PlanStatus::InReview);

    $this->actingAs(memberWithRole($this->workspace, 'approver'))
        ->post(route('socialhq.plan.approve', $month))
        ->assertSessionHasNoErrors();

    expect($this->plan->fresh()->status)->toBe(PlanStatus::Approved);
});

test('the owner approves a draft plan directly', function () {
    $this->theirs->update(['status' => ItemStatus::Planned]);

    $this->actingAs($this->owner)
        ->post(route('socialhq.plan.approve', $this->month->format('Y-m')))
        ->assertSessionHasNoErrors();

    expect($this->plan->fresh()->status)->toBe(PlanStatus::Approved);
});

test('a role without “Comment” is refused on items, post notes and the assistant; a Viewer comments', function () {
    $silent = memberWithRole($this->workspace, [Permission::PostsCreate, Permission::PlanCopy]);
    $viewer = memberWithRole($this->workspace, 'viewer');
    $post = Post::factory()->forAccount($this->channel, ContentType::LinkedInPost)->create(['user_id' => $this->owner->id]);

    $this->actingAs($silent)
        ->postJson(route('socialhq.plan.items.comments.store', $this->mine->id), ['body' => 'Hi'])
        ->assertForbidden()
        ->assertJson(['message' => PlanAccess::refusal(PlanWork::Comment, $this->workspace)]);
    $this->actingAs($silent)
        ->postJson(route('app.posts.notes.store', $post), ['body' => 'Hi'])
        ->assertForbidden();
    TryPostServer::actingAs($silent)->tool(CreatePostNoteTool::class, ['post_id' => $post->id, 'body' => 'Hi'])
        ->assertHasErrors();

    $this->actingAs($viewer)
        ->post(route('socialhq.plan.items.comments.store', $this->mine->id), ['body' => 'Looks right'])
        ->assertSessionHasNoErrors();
    $this->actingAs($viewer)
        ->postJson(route('app.posts.notes.store', $post), ['body' => 'Nice'])
        ->assertCreated();

    expect($post->notes()->count())->toBe(1);
});

/**
 * An item whose copy is approved and that needs no creative: its "Create post" is ready.
 */
function planRolesReadyItem(PlanItem $item): PlanItem
{
    $item->forceFill(['copy_status' => CopyStatus::Approved, 'creative_waived_at' => now(), 'creative_waived_by' => $item->owner_id])->save();
    ItemVersion::factory()->for($item, 'item')->create(['number' => 1, 'created_by' => $item->owner_id, 'caption' => 'Ready to go']);

    return $item->fresh();
}

/**
 * @return array<string, mixed>
 */
function planRolesPost(SocialAccount $channel, int $itemId): array
{
    return [
        'status' => 'draft',
        'content' => 'Ready to go',
        'media' => [],
        'destinations' => [['social_account_id' => $channel->id, 'content_type' => ContentType::LinkedInPost->value]],
        'plan_item_id' => $itemId,
    ];
}

test('a post links to a plan item only when its writer could create that item’s post (R-4)', function () {
    $theirs = planRolesReadyItem($this->theirs);

    // Not their item: refused, nothing saved or linked.
    $this->actingAs($this->editor)
        ->post(route('app.posts.store'), planRolesPost($this->channel, $theirs->id))
        ->assertSessionHasErrors(['plan_item_id' => __('socialhq_production.post.who_creates')]);

    // Their item, but its copy isn't approved.
    $this->actingAs($this->editor)
        ->post(route('app.posts.store'), planRolesPost($this->channel, $this->mine->id))
        ->assertSessionHasErrors(['plan_item_id' => __('socialhq_production.post.errors.not_ready')]);

    expect(Post::query()->count())->toBe(0)
        ->and(DB::table(ItemPosts::TABLE)->count())->toBe(0);

    // Their item, ready: saved and linked.
    $mine = planRolesReadyItem($this->mine);

    $this->actingAs($this->editor)
        ->post(route('app.posts.store'), planRolesPost($this->channel, $mine->id))
        ->assertSessionHasNoErrors();

    expect(DB::table(ItemPosts::TABLE)->where('plan_item_id', $mine->id)->count())->toBe(1)
        ->and($mine->fresh()->hasPosts())->toBeTrue();
});

test('“Create post” on an item needs “Write posts” too (BE-6)', function () {
    $copyOnly = memberWithRole($this->workspace, [Permission::PlanCopy, Permission::Comment]);
    $item = planRolesReadyItem(PlanItem::factory()->for($this->plan, 'plan')->create(['owner_id' => $copyOnly->id, 'social_account_id' => $this->channel->id, 'content_type' => ContentType::LinkedInPost]));

    $this->actingAs($copyOnly)
        ->postJson(route('socialhq.plan.items.post.store', $item->id))
        ->assertForbidden()
        ->assertJson(['message' => __('socialhq_production.post.errors.cannot_write_posts')]);

    $mine = planRolesReadyItem($this->mine);

    $draft = $this->actingAs($this->editor)
        ->postJson(route('socialhq.plan.items.post.store', $mine->id))
        ->assertOk()
        ->json('content');

    expect($draft)->toStartWith('Ready to go');
});

test('opening a post needs membership of its workspace, not just having it selected (BE-9)', function () {
    $post = Post::factory()->forAccount($this->channel, ContentType::LinkedInPost)->create(['user_id' => $this->owner->id]);
    $outsider = workspaceOutsider($this->workspace);
    $viewer = memberWithRole($this->workspace, 'viewer');

    $this->actingAs($outsider)->get(route('app.posts.group.show', $post))->assertForbidden();
    $this->actingAs($viewer)->get(route('app.posts.group.show', $post))->assertOk();
});
