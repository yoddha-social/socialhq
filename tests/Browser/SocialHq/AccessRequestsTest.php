<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Signup\AccessRequest;
use App\SocialHq\Signup\AccessRequests;

/*
 * Roles audit 2026-12-01, R-18 (UX-18): "Let them in" on a sign-up request
 * waits until a workspace is picked, and says so.
 */

test('letting a sign-up in waits for a workspace, then lets them in', function () {
    $owner = User::factory()->create();
    $brandA = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id, 'name' => 'Brand A']);
    $brandB = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id, 'name' => 'Brand B']);

    foreach ([$brandA, $brandB] as $brand) {
        $brand->members()->attach($owner->id, membershipPivot('admin'));
    }

    $owner->update(['current_workspace_id' => $brandA->id]);
    $asha = User::factory()->create(['account_id' => $owner->account_id, 'email_verified_at' => now()]);
    AccessRequests::open($asha, $owner->account);
    $request = AccessRequest::query()->where('user_id', $asha->id)->sole();
    $this->actingAs($owner->fresh());

    $page = visit(route('socialhq.access-requests.index'));
    waitFor($page, "@socialhq-access-approve-{$request->id}");
    $page->click("@socialhq-access-approve-{$request->id}");
    waitFor($page, '@socialhq-access-approve-dialog');

    $page->assertAttribute('@socialhq-access-approve-submit', 'disabled', '')
        ->assertVisible('@socialhq-access-pick-workspace')
        ->click("@socialhq-access-workspace-{$brandB->id}");

    waitForState($page, '@socialhq-access-approve-submit', '! element.disabled');
    $page->assertMissing('@socialhq-access-pick-workspace')
        ->click('@socialhq-access-approve-submit');

    waitForGone($page, '@socialhq-access-approve-dialog');
    waitForDatabase($page, fn (): bool => $brandB->members()->whereKey($asha->id)->exists());

    expect($brandA->members()->whereKey($asha->id)->exists())->toBeFalse();
    $page->assertNoJavaScriptErrors();
});
