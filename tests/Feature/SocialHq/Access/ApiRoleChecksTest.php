<?php

declare(strict_types=1);

use App\Actions\ApiKey\CreateApiKey;
use App\Enums\Post\Status;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Models\Post;
use App\Models\PostNote;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceSignature;
use App\SocialHq\Access\Permission;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roles audit 2026-12-01, R-2 and R-3: the REST API asks a key's person the
 * same questions the app and the assistant ask. Writing posts, labels and
 * signatures is "Write posts"; writing a note is "Comment".
 */
beforeEach(function () {
    socialHqProductionRules();
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->owner->account);
    $this->channel = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::LinkedIn, 'timezone' => 'UTC']);
});

/**
 * A member whose role holds these permissions, and their API key.
 *
 * @param  list<string>  $permissions
 * @return array{0: User, 1: string}
 */
function apiRoleKey(Workspace $workspace, array $permissions): array
{
    $member = memberWithRole($workspace, $permissions);

    return [$member, CreateApiKey::execute($member, $workspace, ['name' => 'Reporting'])['plain_token']];
}

test('a key whose role can’t write posts creates no post, label or signature, and changes none', function () {
    [, $key] = apiRoleKey($this->workspace, [Permission::ApiKeysManage]);
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]);
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);
    $post = ['content' => 'From a reporting key', 'social_account_id' => $this->channel->id, 'content_type' => 'linkedin_post', 'status' => 'draft'];

    $this->withToken($key)->postJson(route('api.posts.store'), $post)->assertForbidden();
    $this->withToken($key)->postJson(route('api.posts.batch.store'), ['posts' => [$post]])->assertForbidden();
    $this->withToken($key)->postJson(route('api.labels.store'), ['name' => 'New', 'color' => '#112233'])->assertForbidden();
    $this->withToken($key)->putJson(route('api.labels.update', $label), ['name' => 'Renamed', 'color' => '#112233'])->assertForbidden();
    $this->withToken($key)->deleteJson(route('api.labels.destroy', $label))->assertForbidden();
    $this->withToken($key)->postJson(route('api.signatures.store'), ['name' => 'New', 'content' => 'Cheers'])->assertForbidden();
    $this->withToken($key)->putJson(route('api.signatures.update', $signature), ['name' => 'Renamed', 'content' => 'Cheers'])->assertForbidden();
    $this->withToken($key)->deleteJson(route('api.signatures.destroy', $signature))->assertForbidden();

    expect(Post::query()->count())->toBe(0)
        ->and($label->fresh()->name)->not->toBe('Renamed')
        ->and($signature->fresh())->not->toBeNull()
        ->and(WorkspaceLabel::query()->where('name', 'New')->exists())->toBeFalse();
});

test('a key whose role writes posts creates and changes them, labels and signatures', function () {
    [, $key] = apiRoleKey($this->workspace, [Permission::ApiKeysManage, Permission::PostsCreate]);
    $label = WorkspaceLabel::factory()->create(['workspace_id' => $this->workspace->id]);
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->withToken($key)->postJson(route('api.posts.store'), ['content' => 'Draft', 'social_account_id' => $this->channel->id, 'content_type' => 'linkedin_post', 'status' => 'draft'])
        ->assertCreated();
    $this->withToken($key)->postJson(route('api.labels.store'), ['name' => 'L'.Str::random(4), 'color' => '#112233'])->assertCreated();
    $this->withToken($key)->putJson(route('api.labels.update', $label), ['name' => 'Renamed', 'color' => '#112233'])->assertOk();
    $this->withToken($key)->deleteJson(route('api.labels.destroy', $label))->assertNoContent();
    $this->withToken($key)->postJson(route('api.signatures.store'), ['name' => 'S'.Str::random(4), 'content' => 'Cheers'])->assertCreated();
    $this->withToken($key)->putJson(route('api.signatures.update', $signature), ['name' => 'Renamed', 'content' => 'Cheers'])->assertOk();
    $this->withToken($key)->deleteJson(route('api.signatures.destroy', $signature))->assertNoContent();

    expect(Post::query()->sole()->status)->toBe(Status::Draft);
});

test('another workspace’s label or signature stays not found, whatever the role', function () {
    [, $key] = apiRoleKey($this->workspace, [Permission::ApiKeysManage]);
    $other = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);

    $this->withToken($key)->putJson(route('api.labels.update', WorkspaceLabel::factory()->create(['workspace_id' => $other->id])), ['name' => 'X', 'color' => '#112233'])
        ->assertNotFound();
    $this->withToken($key)->putJson(route('api.signatures.update', WorkspaceSignature::factory()->create(['workspace_id' => $other->id])), ['name' => 'X', 'content' => 'Y'])
        ->assertNotFound();
});

test('notes through a key follow “Comment”, as in the app, not “Write posts”', function (array $permissions, int $expected) {
    [$member, $key] = apiRoleKey($this->workspace, [Permission::ApiKeysManage, ...$permissions]);
    $post = Post::factory()->forAccount($this->channel, ContentType::LinkedInPost)->create(['status' => Status::Draft, 'content' => 'x', 'user_id' => $this->owner->id]);
    $note = PostNote::factory()->create(['post_id' => $post->id, 'user_id' => $member->id]);

    $this->withToken($key)->postJson(route('api.posts.notes.store', $post), ['body' => 'Looks good'])->assertStatus($expected === Response::HTTP_OK ? Response::HTTP_CREATED : $expected);
    app('auth')->forgetGuards();
    $this->withToken($key)->putJson(route('api.posts.notes.update', [$post, $note]), ['body' => 'Edited'])->assertStatus($expected);

    // The app gives the same answer.
    app('auth')->forgetGuards();
    $this->actingAs($member)->postJson(route('app.posts.notes.store', $post), ['body' => 'From the app'])
        ->assertStatus($expected === Response::HTTP_OK ? Response::HTTP_CREATED : $expected);
})->with([
    'Comment, no Write posts' => [[Permission::Comment], Response::HTTP_OK],
    'Write posts, no Comment' => [[Permission::PostsCreate], Response::HTTP_FORBIDDEN],
]);
