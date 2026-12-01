<?php

declare(strict_types=1);

use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\Repurpose\PauseReason;
use App\Enums\Repurpose\Status as RepurposeStatus;
use App\Enums\SocialAccount\Platform;
use App\Models\Idea;
use App\Models\Post;
use App\Models\Repurpose;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;

/*
 * Roles audit 2026-12-01, the screens that follow the server fixes, clicked
 * through: an approve-only person approves from the Approvals tab (R-8), a
 * Manager is told who disconnects a channel instead of getting the button
 * (R-9), a Viewer reads an idea without an editor (BE-11), and a repurpose
 * paused for its creator says so and runs as whoever resumes it (R-20).
 */

/**
 * @return array{0: User, 1: Workspace, 2: SocialAccount}
 */
function roleScreensSetup(): array
{
    $owner = User::factory()->create(['timezone' => 'UTC']);
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);
    $channel = SocialAccount::factory()->linkedin()->create(['workspace_id' => $workspace->id, 'display_name' => 'Acme Corp', 'timezone' => 'UTC']);

    return [$owner->fresh(), $workspace, $channel];
}

test('an Approver approves a colleague’s post from the Approvals tab, and it is scheduled', function () {
    [, $workspace, $channel] = roleScreensSetup();
    $writer = memberWithRole($workspace, 'editor');
    $approver = memberWithRole($workspace, 'approver', ['timezone' => 'UTC']);
    $post = Post::factory()->forAccount($channel, ContentType::LinkedInPost)->create([
        'user_id' => $writer->id,
        'content' => 'Our new menu is out',
        'status' => PostStatus::PendingApproval,
        'scheduled_at' => now()->addDays(2)->startOfHour(),
        'approval_requested_by' => $writer->id,
        'approval_requested_at' => now(),
    ]);
    $this->actingAs($approver);

    $page = visit(route('app.posts.index', ['tab' => 'approvals']))->resize(1440, 900);
    waitFor($page, "@post-approve-{$post->id}");
    $page->assertPresent("@post-reject-{$post->id}");

    $page->click("@post-approve-{$post->id}");
    waitForDatabase($page, fn (): bool => $post->refresh()->status === PostStatus::Scheduled);

    expect($post->refresh()->approved_by)->toBe($approver->id);
    $page->assertNoJavaScriptErrors();
});

test('a Manager is told who disconnects a channel, and has no Disconnect button', function () {
    [, $workspace, $channel] = roleScreensSetup();
    $manager = memberWithRole($workspace, 'manager');
    $this->actingAs($manager);

    $page = visit(route('app.channels.settings', $channel))->resize(1440, 900);
    waitFor($page, '@channel-row-disconnect');
    $page->assertMissing('@channel-disconnect')
        ->assertSeeIn('@channel-row-disconnect', __('socialhq.channels.disconnect.who_can'));

    $page = visit(route('app.workspace.channels'))->resize(1440, 900);
    waitFor($page, "@channel-menu-{$channel->id}");
    $page->click("@channel-menu-{$channel->id}");
    waitFor($page, "@channel-menu-reconnect-{$channel->id}");
    $page->assertMissing("@channel-disconnect-{$channel->id}")
        ->assertNoJavaScriptErrors();

    expect($channel->fresh())->not->toBeNull();
});

test('a Viewer opens the ideas board from the sidebar and reads an idea, with nothing to edit', function () {
    [$owner, $workspace] = roleScreensSetup();
    $idea = Idea::factory()->create(['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'title' => 'Momo week', 'body' => 'Five days of momo recipes.']);
    $viewer = memberWithRole($workspace, 'viewer');
    $this->actingAs($viewer);

    $page = visit(route('app.create.ideas.index', ['view' => 'gallery']))->resize(1440, 900);
    waitFor($page, "@idea-card-{$idea->id}");
    $page->assertMissing('@ideas-new');

    $page->click("@idea-card-{$idea->id}");
    waitFor($page, '@idea-read');
    $page->assertSeeIn('@idea-read-title', 'Momo week')
        ->assertSeeIn('@idea-read-body', 'Five days of momo recipes.')
        ->assertMissing('@idea-editor')
        ->assertNoJavaScriptErrors();

    $page->click('@idea-read-close');
    waitForGone($page, '@idea-read');

    expect(Idea::query()->sole()->title)->toBe('Momo week');
});

test('a repurpose paused because its creator left says so, and runs as whoever resumes it', function () {
    [$owner, $workspace] = roleScreensSetup();
    $source = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::Instagram]);
    $youtube = SocialAccount::factory()->create(['workspace_id' => $workspace->id, 'platform' => Platform::YouTube]);
    $repurpose = Repurpose::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => null,
        'source_social_account_id' => $source->id,
        'status' => RepurposeStatus::Paused,
        'paused_reason' => PauseReason::CreatorAccess,
        'destinations' => [['social_account_id' => $youtube->id, 'content_type' => ContentType::YouTubeShort->value, 'meta' => []]],
    ]);
    $this->actingAs($owner);

    $page = visit(route('app.repurposes.show', $repurpose))->resize(1440, 900);
    waitFor($page, '@repurpose-health-banner');
    $page->assertSeeIn('@repurpose-health-banner', __('socialhq.repurposes.health.creator_access'));

    $page->click('@resume-repurpose');
    waitForDatabase($page, fn (): bool => $repurpose->refresh()->status === RepurposeStatus::Active);

    expect($repurpose->refresh()->user_id)->toBe($owner->id);
    $page->assertNoJavaScriptErrors();
});
