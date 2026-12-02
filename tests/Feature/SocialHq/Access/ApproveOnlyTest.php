<?php

declare(strict_types=1);

use App\Actions\Post\CreatePosts;
use App\Actions\Post\UpdatePost;
use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Mcp\Servers\TryPostServer;
use App\Mcp\Tools\Post\ApprovePostTool;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\AccessToken;

/**
 * Roles audit 2026-12-01, R-8: "Approve posts" stands on its own. Someone who
 * only approves sees the posts waiting for approval, approves them as asked
 * or at another time (the approval itself schedules them), and sends them
 * back with a note; changing the text still needs "Write posts". Nobody
 * approves a request they made themselves unless they publish directly.
 */
beforeEach(function () {
    Queue::fake();
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn, 'timezone' => 'UTC']);
    $this->writer = memberWithRole($this->workspace, 'editor');
    $this->approver = memberWithRole($this->workspace, 'approver');
});

/**
 * A post the person asked to schedule tomorrow: pending approval for anyone
 * whose role can't publish directly.
 */
function approveOnlyRequest(Workspace $workspace, SocialAccount $channel, User $requester): Post
{
    return CreatePosts::execute($workspace, $requester, [
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->startOfHour()->toIso8601String(),
        'content' => 'Our new menu is out',
        'media' => [],
        'destinations' => [['social_account_id' => $channel->id, 'content_type' => ContentType::LinkedInPost->value, 'meta' => []]],
    ])->sole();
}

test('the built-in Approver approves posts and plan work and comments, and does nothing else', function () {
    expect(Roles::builtIn($this->workspace->account_id, BuiltInRole::Approver)->grantedPermissions())
        ->toBe([Permission::PostsApprove, Permission::PlanApprove, Permission::Comment])
        ->and($this->approver->can('approvePosts', $this->workspace))->toBeTrue()
        ->and($this->approver->can('createPost', $this->workspace))->toBeFalse()
        ->and($this->approver->can('publishDirectly', $this->workspace))->toBeFalse()
        ->and($this->workspace->approvers()->pluck('id'))->toContain($this->approver->id);
});

test('an approve-only person sees a colleague’s pending post and approves it as asked: it is scheduled, not sent back', function () {
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);
    $asked = $post->scheduled_at;
    expect($post->status)->toBe(Status::PendingApproval);

    $this->actingAs($this->approver)->get(route('app.posts.group.show', $post))->assertOk();

    $this->actingAs($this->approver)
        ->put(route('app.posts.approve', $post))
        ->assertSessionHasNoErrors();

    $post->refresh();
    expect($post->status)->toBe(Status::Scheduled)
        ->and($post->scheduled_at->equalTo($asked))->toBeTrue()
        ->and($post->approved_by)->toBe($this->approver->id)
        ->and($post->approvalRequester()?->id)->toBe($this->writer->id);
});

test('an approve-only person approves at another time', function () {
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);
    $other = now()->addDays(3)->startOfHour();

    $this->actingAs($this->approver)
        ->put(route('app.posts.approve', $post), ['scheduled_at' => $other->toIso8601String()])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(Status::Scheduled)
        ->and($post->fresh()->scheduled_at->equalTo($other))->toBeTrue();
});

test('an approve-only person sends a post back with a note', function () {
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    $this->actingAs($this->approver)
        ->put(route('app.posts.reject', $post), ['reason' => 'Use the new logo.'])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(Status::Draft)
        ->and($post->notes()->sole()->body)->toBe('Use the new logo.');
});

test('an approve-only person can’t change the text: the composer is “Write posts”', function () {
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    $this->actingAs($this->approver)
        ->put(route('app.posts.update', $post), ['status' => 'scheduled', 'content' => 'Rewritten by the approver'])
        ->assertForbidden();

    expect($post->fresh()->content)->toContain('Our new menu is out');
});

test('nobody approves their own request unless their role publishes directly', function () {
    $writesAndApproves = memberWithRole($this->workspace, [Permission::PostsCreate, Permission::PostsApprove, Permission::Comment]);
    $own = approveOnlyRequest($this->workspace, $this->channel, $writesAndApproves);

    $this->actingAs($writesAndApproves)
        ->put(route('app.posts.approve', $own))
        ->assertForbidden();

    expect($own->fresh()->status)->toBe(Status::PendingApproval);

    // They may still withdraw it (send it back to drafts).
    $this->actingAs($writesAndApproves)
        ->put(route('app.posts.reject', $own))
        ->assertSessionHasNoErrors();

    expect($own->fresh()->status)->toBe(Status::Draft);

    // Someone else's request they approve as usual.
    $colleagues = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    $this->actingAs($writesAndApproves)
        ->put(route('app.posts.approve', $colleagues))
        ->assertSessionHasNoErrors();

    expect($colleagues->fresh()->status)->toBe(Status::Scheduled);
});

test('rewriting a colleague’s request makes it yours to ask, so you can’t approve your own words', function () {
    $writesAndApproves = memberWithRole($this->workspace, [Permission::PostsCreate, Permission::PostsApprove, Permission::Comment]);
    $request = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    UpdatePost::execute($this->workspace, $request, [
        'status' => 'scheduled',
        'scheduled_at' => now()->addDays(2)->startOfHour()->toIso8601String(),
        'content' => 'Entirely my own words now',
    ], $writesAndApproves);

    expect($request->fresh()->status)->toBe(Status::PendingApproval)
        ->and($request->fresh()->approval_requested_by)->toBe($writesAndApproves->id);

    $this->actingAs($writesAndApproves)
        ->put(route('app.posts.approve', $request))
        ->assertForbidden();

    expect($request->fresh()->status)->toBe(Status::PendingApproval);

    // Someone else approves it as usual.
    $this->actingAs($this->approver)
        ->put(route('app.posts.approve', $request))
        ->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe(Status::Scheduled);
});

test('nobody approves a post they wrote, even when a colleague sent it for approval', function () {
    $writesAndApproves = memberWithRole($this->workspace, [Permission::PostsCreate, Permission::PostsApprove, Permission::Comment]);
    $theirDraft = CreatePosts::execute($this->workspace, $writesAndApproves, [
        'status' => 'draft',
        'content' => 'Written by the approver',
        'media' => [],
        'destinations' => [['social_account_id' => $this->channel->id, 'content_type' => ContentType::LinkedInPost->value, 'meta' => []]],
    ])->sole();

    UpdatePost::execute($this->workspace, $theirDraft, [
        'status' => 'scheduled',
        'scheduled_at' => now()->addDay()->startOfHour()->toIso8601String(),
    ], $this->writer);

    expect($theirDraft->fresh()->status)->toBe(Status::PendingApproval)
        ->and($theirDraft->fresh()->approval_requested_by)->toBe($this->writer->id);

    $this->actingAs($writesAndApproves)
        ->put(route('app.posts.approve', $theirDraft))
        ->assertForbidden();

    expect($theirDraft->fresh()->status)->toBe(Status::PendingApproval);
});

test('someone who publishes directly may approve a request they made', function () {
    $publisher = memberWithRole($this->workspace, 'manager');
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);
    $post->forceFill(['approval_requested_by' => $publisher->id])->save();

    $this->actingAs($publisher)
        ->put(route('app.posts.approve', $post))
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(Status::Scheduled);
});

test('an agent never approves, even for an approver', function () {
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    TryPostServer::actingAs($this->approver->withAccessToken(new AccessToken(['oauth_access_token_id' => 'agent', 'oauth_scopes' => ['mcp:use']])))
        ->tool(ApprovePostTool::class, ['post_id' => $post->id])
        ->assertHasErrors();

    expect($post->fresh()->status)->toBe(Status::PendingApproval);
});

test('a Viewer still doesn’t see a colleague’s pending post', function () {
    $viewer = memberWithRole($this->workspace, 'viewer');
    $post = approveOnlyRequest($this->workspace, $this->channel, $this->writer);

    $this->actingAs($viewer)->get(route('app.posts.group.show', $post))->assertNotFound();
    $this->actingAs($viewer)->put(route('app.posts.approve', $post))->assertForbidden();
});
