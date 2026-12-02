<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;

/**
 * @return array{0: User, 1: Workspace}
 */
function rolesEditorOwner(): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);

    return [$owner->fresh(), $workspace];
}

test('a switch turns on what it needs, says so, and saves', function () {
    [$owner, $workspace] = rolesEditorOwner();
    $editor = Roles::builtIn($workspace->account_id, BuiltInRole::Editor);
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.show', $editor));
    waitFor($page, '@role-switch-repurpose-manage');
    $page->assertMissing('@role-save-bar')
        ->click('@role-switch-repurpose-manage');

    // Repurposes post without review, so they need "Publish without approval".
    waitFor($page, '@role-dependency-note');
    waitForState($page, '@role-switch-posts-publish', "element.getAttribute('aria-checked') === 'true'");
    $page->assertSeeIn('@role-dependency-note', 'Publish without approval')
        ->assertVisible('@role-reset-default')
        ->click('@role-save');

    waitForGone($page, '@role-save-bar');
    waitForDatabase($page, fn (): bool => $editor->fresh()->grants(Permission::RepurposeManage));
    $page->assertNoJavaScriptErrors();

    expect($editor->fresh()->grantedPermissions())->toBe([
        Permission::PostsCreate, Permission::PostsPublish, Permission::RepurposeManage, Permission::PlanCopy, Permission::Comment, Permission::AiUse,
    ]);
});

test('turning a switch off turns off what needs it, and discard brings it back', function () {
    [$owner, $workspace] = rolesEditorOwner();
    $manager = Roles::builtIn($workspace->account_id, BuiltInRole::Manager);
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.show', $manager));
    waitFor($page, '@role-switch-posts-create');
    $page->click('@role-switch-posts-create');

    waitForState($page, '@role-switch-posts-publish', "element.getAttribute('aria-checked') === 'false'");
    // "Approve posts" stands on its own (roles audit R-8): it stays on.
    $page->assertAttribute('@role-switch-repurpose-manage', 'aria-checked', 'false')
        ->assertAttribute('@role-switch-posts-approve', 'aria-checked', 'true')
        ->click('@role-discard');

    waitForGone($page, '@role-save-bar');
    $page->assertAttribute('@role-switch-posts-publish', 'aria-checked', 'true')
        ->assertNoJavaScriptErrors();

    expect($manager->fresh()->grantedPermissions())->toBe(BuiltInRole::Manager->defaultPermissions());
});

test('a custom role is created from another and opened', function () {
    [$owner] = rolesEditorOwner();
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.index'));
    waitFor($page, '@roles-create');
    $page->click('@roles-create');
    waitFor($page, '@create-role-dialog');
    $page->fill('@create-role-name', 'Video producer')
        ->click('@create-role-from-designer')
        ->click('@create-role-submit');

    waitFor($page, '@role-editor');
    waitForDatabase($page, fn (): bool => Role::query()->where('name', 'Video producer')->exists());
    $page->assertSeeIn('@header-title', 'Video producer')->assertNoJavaScriptErrors();

    expect(Role::query()->where('name', 'Video producer')->sole()->grantedPermissions())
        ->toBe(BuiltInRole::Designer->defaultPermissions());
});

test('deleting a role in use picks the new role from the cards, shows the change and counts each person once (R-17)', function () {
    [$owner, $workspace] = rolesEditorOwner();
    $otherBrand = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id]);
    $custom = Role::factory()->withPermissions([Permission::PostsCreate, Permission::PlanCopy, Permission::Comment, Permission::ApiKeysManage])
        ->create(['account_id' => $owner->account_id, 'name' => 'Calendar manager']);
    $nisha = workspaceMember($workspace, 'approval', ['name' => 'Nisha Thapa']);
    Roles::assign($workspace, $nisha->id, $custom);
    $otherBrand->members()->attach($nisha->id, Roles::membershipColumns($custom));
    passportToken($nisha, $workspace);
    $viewer = Roles::builtIn($owner->account_id, BuiltInRole::Viewer);
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.show', $custom));
    waitFor($page, '@role-delete');
    $page->click('@role-delete');
    waitFor($page, '@delete-role-dialog');
    waitFor($page, '@delete-role-diff');

    // One person in two workspaces.
    $page->assertSeeIn('@delete-role-description', '1 person has this role')
        ->assertSeeIn('@delete-role-description', 'in 2 workspaces')
        ->click('@role-choice-viewer');
    waitForState($page, '@role-choice-viewer', "element.getAttribute('aria-checked') === 'true'");
    waitFor($page, '@delete-role-api-keys');
    $page->assertSeeIn('@delete-role-losses', 'Write posts')
        ->assertSeeIn('@delete-role-api-keys', '1 API key')
        ->click('@delete-role-submit');

    waitForDatabase($page, fn (): bool => ! Role::query()->whereKey($custom->id)->exists());

    expect(WorkspaceAccess::of($nisha->fresh(), $workspace)->role?->id)->toBe($viewer->id)
        ->and(WorkspaceAccess::of($nisha->fresh(), $otherBrand)->role?->id)->toBe($viewer->id);
    $page->assertNoJavaScriptErrors();
});
