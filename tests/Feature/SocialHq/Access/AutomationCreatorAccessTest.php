<?php

declare(strict_types=1);

use App\Actions\Post\ScheduleNextOccurrence;
use App\Enums\Post\RecurrenceFrequency;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\Repurpose\PauseReason;
use App\Enums\Repurpose\Status as RepurposeStatus;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Repurpose\ProcessRepurposeItem;
use App\Models\Post;
use App\Models\Repurpose;
use App\Models\RepurposeItem;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Post\MediaAttacher;
use App\Services\Repurpose\CaptionAdapter;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\RoleChanges;
use App\SocialHq\Access\Roles;
use App\SocialHq\Notices\Notice;
use App\SocialHq\Notices\NoticeKind;
use App\SocialHq\Notices\NoticePresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Roles audit 2026-12-01, R-20: an automation runs on its creator's access.
 * When its creator leaves the workspace or loses the switch it needs, it
 * pauses, and everyone who manages members hears about it in the bell.
 */
beforeEach(function () {
    Queue::fake();
    $this->owner = User::factory()->create(['timezone' => 'UTC']);
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->admin = memberWithRole($this->workspace, 'admin');
    $this->source = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::Instagram]);
    $this->destination = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => Platform::YouTube, 'timezone' => 'UTC']);
});

function automationRepurpose(Workspace $workspace, SocialAccount $source, SocialAccount $destination, User $creator): Repurpose
{
    return Repurpose::factory()->active()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $creator->id,
        'source_social_account_id' => $source->id,
        'destinations' => [['social_account_id' => $destination->id, 'content_type' => ContentType::YouTubeShort->value, 'meta' => []]],
    ]);
}

/**
 * Who got a "paused" notice, by user id.
 *
 * @return list<string>
 */
function automationNoticeRecipients(): array
{
    return Notice::query()->where('kind', NoticeKind::AutomationPaused)->pluck('user_id')->sort()->values()->all();
}

test('a repurpose pauses when its creator is given a role that can’t manage repurposes, and who manages members is told', function () {
    $creator = memberWithRole($this->workspace, 'manager');
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $creator);

    Roles::assign($this->workspace, $creator->id, $this->roles['editor']);

    expect($repurpose->fresh()->status)->toBe(RepurposeStatus::Paused)
        ->and($repurpose->fresh()->paused_reason)->toBe(PauseReason::CreatorAccess)
        ->and(automationNoticeRecipients())->toBe(collect([$this->owner->id, $this->admin->id])->sort()->values()->all());

    $notice = NoticePresenter::list(Notice::query()->where('user_id', $this->owner->id)->get())[0];

    expect($notice['title'])->toBe("A repurpose set up by {$creator->name} is paused")
        ->and($notice['body'])->toContain('can no longer manage repurposes')
        ->and($notice['actions'][0]['href'])->toBe(route('app.repurposes.show', $repurpose->id));
});

test('a repurpose pauses when its creator is removed from the workspace', function () {
    $creator = memberWithRole($this->workspace, 'manager');
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $creator);

    $this->actingAs($this->owner)
        ->delete(route('app.members.remove', $creator), ['email' => $creator->email])
        ->assertSessionHasNoErrors();

    expect(DB::table('user_workspace')->where('user_id', $creator->id)->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and($repurpose->fresh()->status)->toBe(RepurposeStatus::Paused)
        ->and($repurpose->fresh()->paused_reason)->toBe(PauseReason::CreatorAccess)
        ->and(automationNoticeRecipients())->toContain($this->owner->id);
});

test('a repurpose pauses when its creator’s role loses “Manage repurposes”', function () {
    $role = Role::factory()->withPermissions([Permission::PostsCreate, Permission::PostsPublish, Permission::RepurposeManage])->create(['account_id' => $this->workspace->account_id]);
    $custom = memberWithRole($this->workspace, $role);
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $custom);

    RoleChanges::update($role, ['permissions' => [Permission::PostsCreate, Permission::PostsPublish]]);

    expect($repurpose->fresh()->status)->toBe(RepurposeStatus::Paused);
});

test('a repurpose whose creator lost access makes no posts when it runs, and pauses', function () {
    $creator = memberWithRole($this->workspace, 'manager');
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $creator);
    $item = RepurposeItem::factory()->for($repurpose)->create();
    // Changed behind the app's back (no role change ran): the job still checks.
    DB::table('user_workspace')->where('user_id', $creator->id)->update(['shq_role_id' => $this->roles['viewer']->id]);

    (new ProcessRepurposeItem($item, 'https://93.184.216.34/v.mp4', 'Caption'))
        ->handle(app(MediaAttacher::class), app(CaptionAdapter::class));

    expect(Post::query()->count())->toBe(0)
        ->and($repurpose->fresh()->status)->toBe(RepurposeStatus::Paused)
        ->and(automationNoticeRecipients())->toContain($this->admin->id);
});

test('a repurpose whose creator still may run it is left alone by a role change', function () {
    $creator = memberWithRole($this->workspace, 'manager');
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $creator);

    Roles::assign($this->workspace, $creator->id, $this->roles['admin']);

    expect($repurpose->fresh()->status)->toBe(RepurposeStatus::Active)
        ->and(automationNoticeRecipients())->toBe([]);
});

test('whoever resumes a repurpose paused for its creator runs it as themselves', function () {
    $creator = memberWithRole($this->workspace, 'manager');
    $repurpose = automationRepurpose($this->workspace, $this->source, $this->destination, $creator);
    Roles::assign($this->workspace, $creator->id, $this->roles['viewer']);

    $this->actingAs($this->owner)
        ->post(route('app.repurposes.resume', $repurpose))
        ->assertSessionHasNoErrors();

    expect($repurpose->fresh()->status)->toBe(RepurposeStatus::Active)
        ->and($repurpose->fresh()->user_id)->toBe($this->owner->id)
        ->and($repurpose->fresh()->paused_reason)->toBeNull();
});

/**
 * A repeating post that just went out.
 */
function automationRepeat(SocialAccount $channel, User $author): Post
{
    return Post::factory()->forAccount($channel)->create([
        'user_id' => $author->id,
        'content' => 'Every week',
        'status' => PostStatus::Published,
        'schedule_mode' => ScheduleMode::Custom,
        'scheduled_at' => now()->subMinute(),
        'meta' => ['title' => 'Weekly'],
        'recurrence_interval' => 1,
        'recurrence_frequency' => RecurrenceFrequency::Week,
        'recurrence_remaining' => 3,
        'recurrence_origin_at' => now()->subMinute(),
    ])->refresh();
}

test('a repeating post whose author can no longer publish directly saves its next copy as a draft and tells who manages members', function () {
    $author = memberWithRole($this->workspace, 'editor');
    $post = automationRepeat($this->destination, $author);

    $next = ScheduleNextOccurrence::execute($post)->sole();

    expect($next->status)->toBe(PostStatus::Draft)
        ->and($next->scheduled_at->isFuture())->toBeTrue()
        ->and($next->isRecurring())->toBeTrue()
        ->and($next->user_id)->toBe($author->id)
        ->and(automationNoticeRecipients())->toBe(collect([$this->owner->id, $this->admin->id])->sort()->values()->all());

    $notice = NoticePresenter::list(Notice::query()->where('user_id', $this->admin->id)->get())[0];

    expect($notice['title'])->toBe("A repeating post by {$author->name} is paused")
        ->and($notice['body'])->toContain('waits in Drafts')
        ->and($notice['actions'][0]['href'])->toBe(route('app.posts.edit', $next->id));
});

test('a repeating post whose author left the workspace pauses the same way', function () {
    $author = memberWithRole($this->workspace, 'manager');
    $post = automationRepeat($this->destination, $author);
    $this->workspace->members()->detach($author->id);

    $next = ScheduleNextOccurrence::execute($post)->sole();

    expect($next->status)->toBe(PostStatus::Draft)
        ->and(NoticePresenter::list(Notice::query()->where('user_id', $this->owner->id)->get())[0]['body'])->toContain('left this workspace');
});

test('a repeating post whose author still publishes directly schedules its next copy', function () {
    $author = memberWithRole($this->workspace, 'manager');
    $post = automationRepeat($this->destination, $author);

    expect(ScheduleNextOccurrence::execute($post)->sole()->status)->toBe(PostStatus::Scheduled)
        ->and(automationNoticeRecipients())->toBe([]);
});
