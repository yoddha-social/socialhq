<?php

declare(strict_types=1);

use App\Enums\PostPlatform\ContentType;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\CreativeKind;
use App\SocialHq\Plan\ItemVersion;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Plan\PlanMonth;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefStage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/*
 * Roles audit 2026-12-01 (R-15, R-16, R-17, R-22, R-24): people who can only
 * read the plan read it as text and are told who acts, never told to act;
 * typed copy survives a refusal; the board keeps cards in their columns and
 * marks work held by someone who can't do it; Publish hides what a Viewer
 * can't use and the post window shows its notes.
 */

/**
 * Sita (owner), a LinkedIn channel and next month's plan.
 *
 * @return array{0: User, 1: Workspace, 2: Collection<string, Role>, 3: ContentPlan, 4: SocialAccount}
 */
function planReadOnlyCompany(): array
{
    $owner = User::factory()->create(['name' => 'Sita Maharjan', 'timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id, 'name' => 'Himal Brew Café']);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    $channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $workspace->id, 'timezone' => 'UTC']);
    // Next month: never in the past, so its suggestions are still open.
    $month = CarbonImmutable::now('UTC')->addMonthNoOverflow()->startOfMonth();
    $plan = ContentPlan::factory()->create(['workspace_id' => $workspace->id, 'month' => $month->toDateString()]);

    return [$owner->fresh(), $workspace, Roles::ensureBuiltIns($workspace->account_id), $plan, $channel];
}

function planReadOnlyMember(Workspace $workspace, Role $role, string $name): User
{
    $member = workspaceMember($workspace, 'approval', ['name' => $name, 'timezone' => 'UTC']);
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

function planReadOnlyItem(ContentPlan $plan, SocialAccount $channel, array $attributes = []): PlanItem
{
    return PlanItem::factory()->create([
        'plan_id' => $plan->id,
        'social_account_id' => $channel->id,
        'platform' => $channel->platform->value,
        'content_type' => ContentType::LinkedInPost,
        'creative' => CreativeKind::None,
        ...$attributes,
    ]);
}

test('a viewer reads an item as text and is told who writes the copy', function () {
    [, $workspace, $roles, $plan, $channel] = planReadOnlyCompany();
    $editor = planReadOnlyMember($workspace, $roles['editor'], 'Rojan Karki');
    $written = planReadOnlyItem($plan, $channel, ['title' => 'Winter blend launch', 'owner_id' => $editor->id]);
    ItemVersion::factory()->for($written, 'item')->create(['caption' => 'Our winter blend is here.', 'hashtags' => '#winter #coffee', 'notes' => null, 'created_by' => $editor->id]);
    $empty = planReadOnlyItem($plan, $channel, ['title' => 'Barista tips reel', 'owner_id' => $editor->id]);
    $this->actingAs(planReadOnlyMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('socialhq.plan.items.show', $written->id));
    waitFor($page, '@item-copy-read');
    $page->assertSeeIn('@item-copy-read-caption', 'Our winter blend is here.')
        ->assertSeeIn('@item-copy-read-hashtags', '#coffee')
        ->assertMissing('@item-copy-read-notes')
        ->assertMissing('@item-copy-form')
        ->assertMissing('@item-copy-save');

    $page = visit(route('socialhq.plan.items.show', $empty->id));
    waitFor($page, '@item-copy-empty');
    $page->assertSeeIn('@item-copy-empty', 'Rojan Karki')
        ->assertMissing('@item-copy-form')
        ->assertNoJavaScriptErrors();
});

test('copy typed before the role changed stays readable after the refused save, with the right reason', function () {
    [, $workspace, $roles, $plan, $channel] = planReadOnlyCompany();
    $editor = planReadOnlyMember($workspace, $roles['editor'], 'Rojan Karki');
    $item = planReadOnlyItem($plan, $channel, ['title' => 'Winter blend launch', 'owner_id' => $editor->id]);
    $this->actingAs($editor);

    $page = visit(route('socialhq.plan.items.show', $item->id));
    waitFor($page, '@item-copy-caption');
    $page->fill('@item-copy-caption', 'Fresh momos, delivered warm.');
    waitForState($page, '@item-copy-save', '!element.disabled');

    // The owner makes Rojan a Viewer while his page is open.
    Roles::assign($workspace, $editor->id, $roles['viewer']);
    $page->click('@item-copy-save');

    waitFor($page, '@item-copy-trapped');
    waitForText($page, '[data-sonner-toast]', 'Sita Maharjan');
    $page->assertSeeIn('@item-copy-read-caption', 'Fresh momos, delivered warm.')
        ->assertVisible('@item-copy-copy-text')
        ->assertNoJavaScriptErrors();

    expect(ItemVersion::query()->where('item_id', $item->id)->count())->toBe(0);
});

test('a viewer reads a plan item in its sheet and is told who handles the AI suggestions', function () {
    [, $workspace, $roles, $plan, $channel] = planReadOnlyCompany();
    $item = planReadOnlyItem($plan, $channel, ['title' => 'Winter blend launch', 'objective' => 'Sell the new blend']);
    PlanItem::factory()->suggested()->create(['plan_id' => $plan->id, 'social_account_id' => $channel->id, 'platform' => $channel->platform->value, 'content_type' => ContentType::LinkedInPost, 'creative' => CreativeKind::None]);
    $this->actingAs(planReadOnlyMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('socialhq.plan.show', PlanMonth::key($plan->month->toImmutable())))->resize(1440, 900);
    waitFor($page, '@plan-suggestions-text');
    $page->assertSeeIn('@plan-suggestions-text', 'someone who manages the plan')
        ->assertMissing('@plan-accept-all');

    $page->click("@plan-item-open-{$item->id}");
    waitFor($page, '@plan-item-read');
    $page->assertSeeIn('@plan-item-sheet-title', __('socialhq_plan.sheet.details_title'))
        ->assertSeeIn('@plan-item-read-title', 'Winter blend launch')
        ->assertSeeIn('@plan-item-read-objective', 'Sell the new blend')
        ->assertMissing('@plan-item-read-angle')
        ->assertMissing('@plan-item-title')
        ->assertMissing('@plan-item-save')
        ->assertNoJavaScriptErrors();
});

test('the board keeps each card\'s menu inside it and marks work its assignee can\'t do', function () {
    [$owner, $workspace, $roles, $plan, $channel] = planReadOnlyCompany();
    $viewer = planReadOnlyMember($workspace, $roles['viewer'], 'Kiran Lama');
    $item = planReadOnlyItem($plan, $channel, ['title' => 'New Year countdown, the long version of the title']);
    $stranded = Brief::factory()->for($item, 'item')->create(['stage' => BriefStage::Todo, 'assignee_id' => $viewer->id]);
    $open = Brief::factory()->for(planReadOnlyItem($plan, $channel), 'item')->create(['stage' => BriefStage::Todo, 'assignee_id' => null]);
    $this->actingAs($owner);

    $page = visit(route('socialhq.plan.production'))->resize(1440, 900);
    waitFor($page, "@board-card-menu-{$stranded->id}");
    waitForState($page, "@board-card-menu-{$stranded->id}", "element.getBoundingClientRect().right <= element.closest('li').getBoundingClientRect().right + 1");
    waitForState($page, "@board-card-channel-{$stranded->id}", "element.getBoundingClientRect().right <= element.closest('li').getBoundingClientRect().right + 1");
    $page->assertVisible("@board-card-stranded-{$stranded->id}")
        ->assertMissing("@board-card-stranded-{$open->id}")
        ->assertVisible("@board-card-unassigned-{$open->id}")
        ->assertNoJavaScriptErrors();
});

test('a viewer follows the board, and the events page doesn\'t ask them to add dates', function () {
    [, $workspace, $roles, $plan, $channel] = planReadOnlyCompany();
    Brief::factory()->for(planReadOnlyItem($plan, $channel), 'item')->create(['stage' => BriefStage::Todo]);
    $this->actingAs(planReadOnlyMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('socialhq.plan.production'))->resize(1440, 900);
    waitFor($page, '@board-follow-note');
    $page->assertMissing('@board-approvers-note');

    $page = visit(route('socialhq.plan.events.index'));
    waitFor($page, '@socialhq-events-first-use');
    $page->assertSee(__('socialhq_events.empty.title_member'))
        ->assertMissing('@socialhq-events-add-first')
        ->assertNoJavaScriptErrors();
});

test('a viewer has no Approvals tab and reads a post\'s notes in its window', function () {
    [$owner, $workspace, $roles, , $channel] = planReadOnlyCompany();
    $post = Post::factory()->forAccount($channel)->scheduled()->create([
        'user_id' => $owner->id,
        'content' => 'Saturday open mic is on.',
        'scheduled_at' => now('UTC')->addDays(3),
    ]);
    $this->actingAs(planReadOnlyMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('app.posts.index'));
    waitFor($page, '@publish-tab-queue');
    $page->assertMissing('@publish-tab-approvals');

    waitFor($page, "@post-open-{$post->id}");
    $page->click("@post-open-{$post->id}");
    waitFor($page, "@post-details-notes-{$post->id}");
    waitFor($page, "@post-details-notes-{$post->id} @note-composer");
    $page->assertNoJavaScriptErrors();
});
