<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\ItemReview;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Plan\ReviewKind;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefFile;
use App\SocialHq\Production\BriefStage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Production's default disk is a public bucket: brief files must never land there.
    config(['filesystems.default' => 'public']);
    Storage::fake('public');
    Storage::fake('local');

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->workspace->members()->attach($this->owner->id, membershipPivot('admin'));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();

    $plan = ContentPlan::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->item = PlanItem::factory()->create(['plan_id' => $plan->id]);
    $this->brief = Brief::factory()->for($this->item, 'item')->create();
    $this->designer = workspaceMember($this->workspace, 'approval');
});

function uploadCreative(object $test, User $user, ?UploadedFile $file = null, ?string $note = null): TestResponse
{
    return $test->actingAs($user)->post(route('socialhq.plan.items.brief.files.store', $test->item->id), [
        'file' => $file ?? UploadedFile::fake()->image('draft.png', 200, 250),
        'note' => $note,
    ]);
}

test('an upload is stored privately under the brief and starts work on it', function () {
    uploadCreative($this, $this->designer, note: 'First take')->assertSessionHasNoErrors();

    $file = BriefFile::query()->sole();

    expect($file->round)->toBe(1)
        ->and($file->path)->toStartWith("socialhq/briefs/{$this->brief->id}/")
        ->and($file->mime_type)->toBe('image/png')
        ->and($file->note)->toBe('First take')
        ->and($file->uploaded_by)->toBe($this->designer->id)
        ->and($this->brief->fresh()->stage)->toBe(BriefStage::InProgress);

    // On the private disk, never the default (public) one.
    Storage::disk('local')->assertExists($file->path);
    Storage::disk('public')->assertMissing($file->path);

    $this->actingAs($this->designer)->get(route('socialhq.plan.items.show', $this->item->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('brief.current_round', 1)
            ->where('brief.rounds.0.round', 1)
            ->where('brief.rounds.0.files.0.type', 'image')
            ->where('brief.rounds.0.files.0.url', route('socialhq.plan.items.brief.files.show', ['item' => $this->item->id, 'file' => $file->id])));
});

test('only allowed types and sizes are accepted', function () {
    uploadCreative($this, $this->designer, UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))->assertSessionHasErrors('file');
    uploadCreative($this, $this->designer, UploadedFile::fake()->create('clip.webm', 10, 'video/webm'))->assertSessionHasErrors('file');

    config(['trypost.media.max_size_mb.image' => 1]);
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('huge.png')->size(2048))->assertSessionHasErrors('file');

    uploadCreative($this, $this->designer, UploadedFile::fake()->create('deck.pdf', 50, 'application/pdf'))->assertSessionHasNoErrors();

    expect(BriefFile::query()->pluck('mime_type')->all())->toBe(['application/pdf']);
});

test('files are served only to the workspace, through the app', function () {
    uploadCreative($this, $this->designer);
    $file = BriefFile::query()->sole();
    $url = route('socialhq.plan.items.brief.files.show', ['item' => $this->item->id, 'file' => $file->id]);

    $this->actingAs($this->designer)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

    $this->actingAs(workspaceOutsider($this->workspace))->get($url)->assertForbidden();

    $stranger = User::factory()->create();
    $otherWorkspace = Workspace::factory()->create(['account_id' => $stranger->account_id, 'user_id' => $stranger->id]);
    $otherWorkspace->members()->attach($stranger->id, membershipPivot('admin'));
    $stranger->update(['current_workspace_id' => $otherWorkspace->id]);
    $this->actingAs($stranger->fresh())->get($url)->assertNotFound();

    // A file id from another brief is not found under this item.
    $otherBrief = Brief::factory()->create();
    $foreign = BriefFile::query()->create(['brief_id' => $otherBrief->id, 'round' => 1, 'path' => 'x.png', 'original_name' => 'x.png', 'mime_type' => 'image/png', 'size' => 1]);
    $this->actingAs($this->designer)->get(route('socialhq.plan.items.brief.files.show', ['item' => $this->item->id, 'file' => $foreign->id]))->assertNotFound();
});

test('a round is reviewed: changes need a note, only approvers decide, the next upload starts a new round', function () {
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id))->assertSessionHasErrors('creative');

    uploadCreative($this, $this->designer);
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.success', __('socialhq_production.flash.creative_submitted'));
    expect($this->brief->fresh()->stage)->toBe(BriefStage::InReview);

    // No uploads while in review.
    uploadCreative($this, $this->designer)->assertSessionHasErrors('file');

    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 1])->assertForbidden();
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.request-changes', $this->item->id), ['note' => '', 'round' => 1])->assertSessionHasErrors('note');
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.request-changes', $this->item->id), ['note' => 'Bigger logo', 'round' => 1])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.success', __('socialhq_production.flash.changes_requested'));
    expect($this->brief->fresh()->stage)->toBe(BriefStage::ChangesRequested);

    // The reviewed round can't be sent again without new files.
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id))->assertSessionHasErrors('creative');

    uploadCreative($this, $this->designer, UploadedFile::fake()->image('v2.png'));
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('v2-alt.png'));
    expect(BriefFile::query()->orderBy('id')->pluck('round')->all())->toBe([1, 2, 2])
        ->and($this->brief->fresh()->stage)->toBe(BriefStage::InProgress);

    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id));
    // An approval of the round the approver saw before round 2 arrived is refused.
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 1])
        ->assertSessionHasErrors(['creative' => __('socialhq_production.review.errors.changed')]);
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 2])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.success', __('socialhq_production.flash.creative_approved'));

    $brief = $this->brief->fresh();
    $thread = ItemReview::query()->where('brief_id', $brief->id)->orderBy('id')->get();

    expect($brief->stage)->toBe(BriefStage::Approved)
        ->and($brief->approved_by)->toBe($this->owner->id)
        ->and($brief->approved_at)->not->toBeNull()
        ->and($thread->map(fn (ItemReview $review): string => "{$review->kind->value}:{$review->round}")->all())
        ->toBe(['submitted:1', 'changes_requested:1', 'submitted:2', 'approved:2'])
        ->and($thread->firstWhere('kind', ReviewKind::ChangesRequested)->body)->toBe('Bigger logo');

    // Approved creative takes no more uploads.
    uploadCreative($this, $this->designer)->assertSessionHasErrors('file');
});

test('uploads and reviews never reach another workspace\'s brief', function () {
    $other = Brief::factory()->create();

    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.files.store', $other->item_id), ['file' => UploadedFile::fake()->image('a.png')])->assertNotFound();
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.submit', $other->item_id))->assertNotFound();
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $other->item_id), ['round' => 1])->assertNotFound();

    expect(BriefFile::query()->count())->toBe(0);
});

test('a file\'s stored name and served type come from its content, not its name', function () {
    // A real upload (not a fake, whose type follows its name), so the type is sniffed from the bytes.
    $path = tempnam(sys_get_temp_dir(), 'shq-test-');
    file_put_contents($path, UploadedFile::fake()->image('page.png', 120, 120)->getContent());
    $disguised = new UploadedFile($path, 'page.html', 'text/html', null, true);

    uploadCreative($this, $this->designer, $disguised)->assertSessionHasNoErrors();

    $file = BriefFile::query()->sole();

    expect($file->path)->toEndWith('.png')
        ->and($file->mime_type)->toBe('image/png')
        ->and($file->original_name)->toBe('page.html');

    $this->actingAs($this->designer)->get(route('socialhq.plan.items.brief.files.show', ['item' => $this->item->id, 'file' => $file->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('a round can\'t be decided unless it is in review with files', function () {
    $this->brief->update(['stage' => BriefStage::InReview]);

    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 1])->assertSessionHasErrors('creative');

    expect($this->brief->fresh()->stage)->toBe(BriefStage::InReview);
});

test('deleting an item removes its brief files from storage', function () {
    uploadCreative($this, $this->designer);
    $path = BriefFile::query()->sole()->path;

    $this->item->delete();

    Storage::disk('local')->assertMissing($path);
    expect(Brief::query()->count())->toBe(0);
});

test('deleting a brand deletes its creative files', function () {
    $path = 'socialhq/briefs/test/final.png';
    Storage::disk('local')->put($path, 'png');
    $brief = Brief::factory()->create();
    BriefFile::query()->create(['brief_id' => $brief->id, 'round' => 1, 'path' => $path, 'original_name' => 'final.png', 'mime_type' => 'image/png', 'size' => 3]);

    $brief->workspace->delete();

    Storage::disk('local')->assertMissing($path);
});

test('a file of the open round can be removed, and a round left empty goes back to where it was', function () {
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('draft.png'));
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('draft-again.png'));
    [$keep, $repeat] = BriefFile::query()->orderBy('id')->get()->all();

    $this->actingAs($this->designer)->get(route('socialhq.plan.items.show', $this->item->id))
        ->assertInertia(fn (Assert $page) => $page->where('brief.open_round', 1));

    $this->actingAs($this->designer)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $repeat->id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.success', __('socialhq_production.flash.file_removed'));

    Storage::disk('local')->assertMissing($repeat->path);
    Storage::disk('local')->assertExists($keep->path);
    expect(BriefFile::query()->pluck('id')->all())->toBe([$keep->id])
        ->and($this->brief->fresh()->stage)->toBe(BriefStage::InProgress);

    // The round's last file: nothing was made yet, so the brief is back in To do.
    $this->actingAs($this->designer)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $keep->id]));
    expect(BriefFile::query()->count())->toBe(0)
        ->and($this->brief->fresh()->stage)->toBe(BriefStage::Todo);

    // A new round sent back with changes: emptying the next round puts it back in Changes requested.
    uploadCreative($this, $this->designer);
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id));
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.request-changes', $this->item->id), ['note' => 'Bigger logo', 'round' => 1]);
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('v2.png'));
    $second = BriefFile::query()->where('round', 2)->sole();

    $this->actingAs($this->designer)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $second->id]))->assertSessionHasNoErrors();

    expect(BriefFile::query()->pluck('round')->all())->toBe([1])
        ->and($this->brief->fresh()->stage)->toBe(BriefStage::ChangesRequested);

    $this->actingAs($this->designer)->get(route('socialhq.plan.items.show', $this->item->id))
        ->assertInertia(fn (Assert $page) => $page->where('brief.open_round', null)->where('brief.next_round', 2));
});

test('files of a round that went for review stay', function () {
    uploadCreative($this, $this->designer);
    $file = BriefFile::query()->sole();
    $remove = fn (User $user): TestResponse => $this->actingAs($user)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $file->id]));

    // In review.
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id));
    $remove($this->designer)->assertSessionHasErrors(['file' => __('socialhq_production.creative.errors.cannot_remove')]);
    $remove($this->owner)->assertSessionHasErrors('file');

    // Sent back: the reviewed round is the record of what was reviewed.
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.request-changes', $this->item->id), ['note' => 'Bigger logo', 'round' => 1]);
    $remove($this->designer)->assertSessionHasErrors('file');

    // Approved.
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('v2.png'));
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id));
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 2]);
    $final = BriefFile::query()->where('round', 2)->sole();
    $this->actingAs($this->designer)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $final->id]))->assertSessionHasErrors('file');

    Storage::disk('local')->assertExists($file->path);
    Storage::disk('local')->assertExists($final->path);
    expect(BriefFile::query()->count())->toBe(2);

    // Someone outside the workspace can't reach it at all.
    $remove(workspaceOutsider($this->workspace))->assertForbidden();
});

test('removing never reaches another brief\'s file', function () {
    uploadCreative($this, $this->designer);
    $path = 'socialhq/briefs/other/x.png';
    Storage::disk('local')->put($path, 'png');
    $otherBrief = Brief::factory()->create(['stage' => BriefStage::InProgress]);
    $foreign = BriefFile::query()->create(['brief_id' => $otherBrief->id, 'round' => 1, 'path' => $path, 'original_name' => 'x.png', 'mime_type' => 'image/png', 'size' => 3]);

    // Under this item, another brief's file is not this brief's: nothing is removed.
    $this->actingAs($this->designer)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $foreign->id]));
    // Through the other item, this workspace's people get a 404.
    $this->actingAs($this->owner)->delete(route('socialhq.plan.items.brief.files.destroy', ['item' => $otherBrief->item_id, 'file' => $foreign->id]))->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($path);
});

test('removing a file is creative work on the brief, as uploading is: a Viewer can\'t', function () {
    uploadCreative($this, $this->designer);
    $file = BriefFile::query()->sole();

    $this->actingAs(memberWithRole($this->workspace, 'viewer'))
        ->deleteJson(route('socialhq.plan.items.brief.files.destroy', ['item' => $this->item->id, 'file' => $file->id]))
        ->assertForbidden();

    expect($file->fresh())->not->toBeNull();
    Storage::disk('local')->assertExists($file->path);
});

test('an approver reopens an approved creative so new files can replace it', function () {
    uploadCreative($this, $this->designer);
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.submit', $this->item->id));

    // Only an approved creative is reopened.
    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.reopen', $this->item->id))
        ->assertSessionHasErrors(['creative' => __('socialhq_production.creative.errors.cannot_reopen')]);

    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.approve', $this->item->id), ['round' => 1]);

    // Members who don't approve can't reopen it.
    $this->actingAs($this->designer)->post(route('socialhq.plan.items.brief.reopen', $this->item->id))->assertForbidden();
    expect($this->brief->fresh()->stage)->toBe(BriefStage::Approved);

    $this->actingAs($this->owner)->post(route('socialhq.plan.items.brief.reopen', $this->item->id))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.success', __('socialhq_production.flash.creative_reopened'));

    $brief = $this->brief->fresh();
    expect($brief->stage)->toBe(BriefStage::InProgress)
        ->and($brief->approved_at)->toBeNull()
        ->and(ItemReview::query()->where('brief_id', $brief->id)->latest('id')->first())
        ->kind->toBe(ReviewKind::Reopened)
        ->round->toBe(1)
        ->user_id->toBe($this->owner->id);

    // The approved round stays; the replacement is round 2.
    uploadCreative($this, $this->designer, UploadedFile::fake()->image('replacement.png'))->assertSessionHasNoErrors();
    expect(BriefFile::query()->orderBy('id')->pluck('round')->all())->toBe([1, 2]);

    $this->actingAs($this->designer)->get(route('socialhq.plan.items.show', $this->item->id))
        ->assertInertia(fn (Assert $page) => $page->where('brief.open_round', 2));
});
