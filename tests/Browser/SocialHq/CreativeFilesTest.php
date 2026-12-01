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
use Illuminate\Support\Facades\Storage;

/*
 * The creative's files on a plan item, clicked through: a file of the round
 * not yet sent for review can be removed, and an approver reopens an
 * approved creative so new files can replace it.
 */

beforeEach(function () {
    Storage::fake('local');
    Storage::fake((string) config('filesystems.default'));
});

/**
 * An admin (an approver) with a plan item whose brief has one file in round 1.
 *
 * @return array{0: User, 1: Brief, 2: BriefFile}
 */
function creativeFilesSetup(BriefStage $stage): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id, 'account_id' => $user->account_id]);
    $workspace->members()->attach($user->id, membershipPivot('admin'));
    $user->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($user->account);

    $plan = ContentPlan::factory()->create(['workspace_id' => $workspace->id]);
    $item = PlanItem::factory()->create(['plan_id' => $plan->id, 'title' => 'Tihar greeting']);
    $brief = Brief::factory()->for($item, 'item')->create(['stage' => $stage]);

    $path = "socialhq/briefs/{$brief->id}/draft.png";
    Storage::disk('local')->put($path, 'png');
    $file = BriefFile::query()->create(['brief_id' => $brief->id, 'round' => 1, 'path' => $path, 'original_name' => 'draft.png', 'mime_type' => 'image/png', 'size' => 3, 'uploaded_by' => $user->id]);

    return [$user->fresh(), $brief, $file];
}

test('a file of the round not yet sent for review is removed, and stays gone after a reload', function () {
    [$user, $brief, $file] = creativeFilesSetup(BriefStage::InProgress);
    $this->actingAs($user);

    $page = visit(route('socialhq.plan.items.show', $brief->item_id))->resize(1440, 900);
    waitFor($page, "@item-creative-remove-{$file->id}");

    $page->click("@item-creative-remove-{$file->id}");
    waitFor($page, '@item-creative-confirm');
    $page->click('@item-creative-confirm-button');

    waitForDatabase($page, fn (): bool => BriefFile::query()->whereKey($file->id)->doesntExist());
    waitForGone($page, "@item-creative-file-{$file->id}");

    expect($brief->refresh()->stage)->toBe(BriefStage::Todo);
    Storage::disk('local')->assertMissing($file->path);

    $page = visit(route('socialhq.plan.items.show', $brief->item_id))->resize(1440, 900);
    waitFor($page, '@item-creative-empty');
    $page->assertNoJavaScriptErrors();
});

test('an approver reopens the approved creative, and the upload comes back', function () {
    [$user, $brief, $file] = creativeFilesSetup(BriefStage::Approved);
    $brief->forceFill(['approved_at' => now(), 'approved_by' => $user->id])->save();
    ItemReview::query()->create(['item_id' => $brief->item_id, 'brief_id' => $brief->id, 'round' => 1, 'user_id' => $user->id, 'kind' => ReviewKind::Approved]);
    $this->actingAs($user);

    $page = visit(route('socialhq.plan.items.show', $brief->item_id))->resize(1440, 900);
    waitFor($page, '@item-creative-approved');
    waitForGone($page, "@item-creative-remove-{$file->id}");

    $page->click('@item-creative-reopen');
    waitFor($page, '@item-creative-confirm');
    $page->click('@item-creative-confirm-button');

    waitForDatabase($page, fn (): bool => $brief->refresh()->stage === BriefStage::InProgress);
    waitFor($page, '@item-creative-upload');

    // The approved round stays: its file is still there and can't be removed.
    $page = visit(route('socialhq.plan.items.show', $brief->item_id))->resize(1440, 900);
    waitFor($page, '@item-creative-upload');
    waitFor($page, "@item-creative-file-{$file->id}");
    waitForGone($page, "@item-creative-remove-{$file->id}");
    $page->assertNoJavaScriptErrors();
});
