<?php

declare(strict_types=1);

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\PlanItem;

/**
 * QA 2026-11-18 item 10: the members page, a pending invite's access, the
 * invite dialog after sending, and the workspace page's delete section.
 *
 * @return array{0: User, 1: Workspace}
 */
function membersSettingsOwner(): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    return [$owner->fresh(), $workspace];
}

test('the invite dialog stays open after sending and invites another', function () {
    [$owner] = membersSettingsOwner();
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, '@invite-member-button');
    $page->click('@invite-member-button');
    waitFor($page, '@invite-email');
    // Roles audit R-18 (UX-13): the dialog names the workspace, and "Compare roles" opens a new tab, keeping the form.
    $page->assertSeeIn('@invite-member-title', $owner->currentWorkspace->name)
        ->assertAttribute('@invite-compare-roles', 'target', '_blank')
        ->fill('@invite-email', 'first.person@example.com')
        ->click('@invite-member-submit');

    waitFor($page, '@invite-member-sent');
    $page->assertVisible('@invite-member-dialog')
        ->assertSeeIn('@invite-member-sent', 'first.person@example.com')
        ->assertMissing('@invite-email');

    expect(Invite::query()->where('email', 'first.person@example.com')->exists())->toBeTrue();

    $page->click('@invite-member-another');
    waitFor($page, '@invite-email');
    $page->assertValue('@invite-email', '')
        ->assertMissing('@invite-member-sent')
        ->fill('@invite-email', 'second.person@example.com')
        ->click('@invite-member-submit');

    waitForText($page, '@invite-member-sent', 'second.person@example.com');
    $page->click('@invite-member-done');
    waitForGone($page, '@invite-member-dialog');

    expect(Invite::query()->where('email', 'second.person@example.com')->exists())->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

test('editing a pending invite saves the role it joins with', function () {
    [$owner, $workspace] = membersSettingsOwner();
    $editor = Roles::builtIn($workspace->account_id, BuiltInRole::Editor);
    $manager = Roles::builtIn($workspace->account_id, BuiltInRole::Manager);
    $invite = Invite::factory()->create([
        'account_id' => $workspace->account_id,
        'invited_by' => $owner->id,
        'email' => 'pending.person@example.com',
        'workspaces' => [$workspace->id],
        ...Roles::membershipColumns($editor),
    ]);
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, "@invite-edit-{$invite->id}");
    $page->assertSeeIn("@invite-badge-{$invite->id}", 'Editor')
        ->click("@invite-edit-{$invite->id}");
    waitFor($page, '@edit-invite-dialog');

    $page->assertSeeIn('@edit-invite-email', 'pending.person@example.com')
        ->assertAttribute('@role-choice-editor', 'aria-checked', 'true')
        ->click('@role-choice-manager');
    waitForState($page, '@role-choice-manager', "element.getAttribute('aria-checked') === 'true'");
    $page->click('@edit-invite-submit');

    waitForGone($page, '@edit-invite-dialog');
    waitForDatabase($page, fn (): bool => $invite->fresh()->shq_role_id === $manager->id);
    waitForText($page, "@invite-badge-{$invite->id}", 'Manager');

    // The flags mirror the role: a Manager publishes without approval and doesn't manage members.
    expect($invite->fresh()->is_admin)->toBeFalse()
        ->and($invite->fresh()->requires_approval)->toBeFalse();
    $page->assertNoJavaScriptErrors();
});

test('the workspace page keeps the delete section closed until it is opened', function () {
    [$owner] = membersSettingsOwner();
    Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $this->actingAs($owner);

    $page = visit(route('app.workspace.settings'));
    waitFor($page, '@workspace-danger-zone-toggle');
    $page->assertAriaAttribute('@workspace-danger-zone-toggle', 'expanded', 'false')
        ->assertMissing('@workspace-danger-zone-content')
        ->assertMissing('@workspace-delete-button')
        ->click('@workspace-danger-zone-toggle');

    waitFor($page, '@workspace-delete-button');
    $page->assertAriaAttribute('@workspace-danger-zone-toggle', 'expanded', 'true')
        ->assertVisible('@workspace-danger-zone-content')
        ->assertNoJavaScriptErrors();
});

test('a teammate from another workspace is added with a role, without an invite (R-7)', function () {
    [$owner, $workspace] = membersSettingsOwner();
    $otherBrand = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id, 'name' => 'Bakery']);
    $pat = User::factory()->create(['account_id' => $owner->account_id, 'name' => 'Pat Rai']);
    $otherBrand->members()->attach($pat->id, Roles::membershipColumns(Roles::builtIn($owner->account_id, BuiltInRole::Editor)));
    $manager = Roles::builtIn($owner->account_id, BuiltInRole::Manager);
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, '@add-team-member-button');
    $page->click('@add-team-member-button');
    waitFor($page, '@add-team-member-dialog');
    $page->assertSeeIn('@add-team-member-dialog', $workspace->name);
    waitForState($page, "@add-team-member-person-{$pat->id}", "element.getAttribute('aria-checked') === 'true'");
    $page->click('@role-choice-manager');
    waitForState($page, '@role-choice-manager', "element.getAttribute('aria-checked') === 'true'");
    $page->click('@add-team-member-submit');

    waitForGone($page, '@add-team-member-dialog');
    waitFor($page, "@member-row-{$pat->id}");
    waitForDatabase($page, fn (): bool => WorkspaceAccess::of($pat->fresh(), $workspace)->role?->id === $manager->id);

    expect(Invite::query()->count())->toBe(0);
    $page->assertSeeIn("@member-row-{$pat->id}", 'Pat Rai')
        ->assertMissing('@add-team-member-button')
        ->assertNoJavaScriptErrors();
});

test('removing a member names them and the workspace, shows their work, and takes their email (R-17)', function () {
    [$owner, $workspace] = membersSettingsOwner();
    $rojan = workspaceMember($workspace, 'approval', ['name' => 'Rojan Karki']);
    Roles::assign($workspace, $rojan->id, Roles::builtIn($owner->account_id, BuiltInRole::Editor));
    $plan = ContentPlan::factory()->create(['workspace_id' => $workspace->id]);
    PlanItem::factory()->create(['plan_id' => $plan->id, 'owner_id' => $rojan->id, 'title' => 'Winter blend launch']);
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, "@member-remove-{$rojan->id}");
    $page->click("@member-remove-{$rojan->id}");
    waitFor($page, '@confirm-delete-modal');
    waitFor($page, '@member-work-items');

    $page->assertSeeIn('@confirm-delete-modal', "Remove Rojan Karki from {$workspace->name}?")
        ->assertSeeIn('@member-work-items', 'Owns 1 plan item')
        ->assertSeeIn('@member-work', 'Winter blend launch')
        ->assertVisible('@member-work-plan-link')
        ->assertAttribute('@confirm-delete-action', 'disabled', '')
        ->fill('@confirm-delete-input', $rojan->email)
        ->click('@confirm-delete-action');

    waitForGone($page, '@confirm-delete-modal');
    waitForDatabase($page, fn (): bool => ! $workspace->members()->whereKey($rojan->id)->exists());
    waitForGone($page, "@member-row-{$rojan->id}");
    $page->assertNoJavaScriptErrors();
});

test('an expired invite shows as expired and Resend gives it 14 more days (R-1)', function () {
    [$owner, $workspace] = membersSettingsOwner();
    $invite = Invite::factory()->expired()->create([
        'account_id' => $workspace->account_id,
        'invited_by' => $owner->id,
        'email' => 'late.person@example.com',
        'workspaces' => [$workspace->id],
        ...Roles::membershipColumns(Roles::builtIn($workspace->account_id, BuiltInRole::Editor)),
    ]);
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, "@invite-expired-{$invite->id}");
    $page->click("@invite-resend-{$invite->id}");

    waitForDatabase($page, fn (): bool => $invite->fresh()->isOpen());
    waitForGone($page, "@invite-expired-{$invite->id}");
    $page->assertNoJavaScriptErrors();
});
