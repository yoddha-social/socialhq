<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Collection;

/*
 * Roles audit 2026-12-01 (R-13, R-14, R-18, R-23): people find their own role
 * and who changes it, a changed built-in role shows what it really does, the
 * role editor asks before dropping unsaved switches, and the roles screens
 * work by keyboard.
 */

/**
 * The owner, Sita, and the company's built-in roles.
 *
 * @return array{0: User, 1: Workspace, 2: Collection<string, Role>}
 */
function rolesClarityCompany(): array
{
    $owner = User::factory()->create(['name' => 'Sita Maharjan']);
    $workspace = Workspace::factory()->create(['user_id' => $owner->id, 'account_id' => $owner->account_id, 'name' => 'Himal Brew Café']);
    $workspace->members()->attach($owner->id, membershipPivot('admin'));
    $owner->update(['current_workspace_id' => $workspace->id]);
    subscribeAccount($owner->account);

    return [$owner->fresh(), $workspace, Roles::ensureBuiltIns($workspace->account_id)];
}

function rolesClarityMember(Workspace $workspace, Role $role, string $name): User
{
    $member = workspaceMember($workspace, 'approval', ['name' => $name]);
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

test('a viewer finds their role and who changes it in the workspace menu', function () {
    [, $workspace, $roles] = rolesClarityCompany();
    $this->actingAs(rolesClarityMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('app.posts.index'));
    waitFor($page, '@socialhq-workspace-switcher');
    $page->click('@socialhq-workspace-switcher');

    waitFor($page, '@socialhq-your-role');
    $page->assertSeeIn('@socialhq-your-role-name', 'Viewer')
        ->assertSeeIn('@socialhq-your-role-line', __('socialhq_roles.built_in.viewer'))
        ->assertSeeIn('@socialhq-your-role-ask', 'Sita Maharjan')
        ->assertNoJavaScriptErrors();
});

test('a designer reads their role in short on Profile, and a changed role says what it now does', function () {
    [, $workspace, $roles] = rolesClarityCompany();
    // The owner gave Designer "Write posts": its fixed sentence no longer holds (UX-2).
    $roles['designer']->forceFill(['permissions' => [...BuiltInRole::Designer->defaultPermissions(), Permission::PostsCreate]])->save();
    $this->actingAs(rolesClarityMember($workspace, $roles['designer']->fresh(), 'Bikash Rai'));

    $page = visit(route('app.profile.edit'));
    waitFor($page, '@profile-your-role');
    $page->assertSeeIn('@profile-your-role', 'Himal Brew Café')
        ->assertSeeIn('@profile-your-role-name', 'Designer')
        ->assertSeeIn('@profile-your-role-line', 'Writes posts that wait for approval')
        ->assertSeeIn('@profile-your-role-summary', __('socialhq_roles.editor.summary.plan_creative'))
        ->assertSeeIn('@profile-your-role-ask', 'Sita Maharjan')
        ->assertNoJavaScriptErrors();
});

test('the role editor asks before leaving with unsaved switches, and reads out what else changed', function () {
    [$owner, $workspace] = rolesClarityCompany();
    $editor = Roles::builtIn($workspace->account_id, BuiltInRole::Editor);
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.show', $editor));
    waitFor($page, '@role-switch-repurpose-manage');
    // Repurposes need "Publish without approval", which turns on with it and is read out.
    $page->click('@role-switch-repurpose-manage');
    waitFor($page, '@role-save-bar');
    waitForText($page, '@role-dependency-status', __('socialhq_roles.permissions.posts.publish.label'));

    // Staying keeps the change; leaving drops it.
    $page->click('@roles-crumb-0');
    waitFor($page, '@role-unsaved-dialog');
    $page->click('@role-unsaved-keep');
    waitForGone($page, '@role-unsaved-dialog');
    $page->assertAttribute('@role-switch-repurpose-manage', 'aria-checked', 'true');

    $page->click('@roles-crumb-0');
    waitFor($page, '@role-unsaved-dialog');
    $page->click('@role-unsaved-discard');
    waitForPath($page, parse_url(route('socialhq.roles.index'), PHP_URL_PATH));
    waitFor($page, '@roles-list');
    $page->assertNoJavaScriptErrors();

    expect($editor->fresh()->grantedPermissions())->toBe(BuiltInRole::Editor->defaultPermissions());
});

test('the compare table explains a permission by click and says yes or no in every cell', function () {
    [$owner] = rolesClarityCompany();
    $this->actingAs($owner);

    $page = visit(route('socialhq.roles.compare'));
    waitFor($page, '@roles-matrix-hint-posts-create');
    waitForState($page, '@roles-matrix-cell-posts-create-viewer', "element.textContent.includes('".__('socialhq_roles.compare.no')."')");
    waitForState($page, '@roles-matrix-cell-posts-create-editor', "element.textContent.includes('".__('socialhq_roles.compare.yes')."')");

    $page->click('@roles-matrix-hint-posts-create');
    waitFor($page, '@roles-matrix-hint-posts-create-text');
    $page->assertSeeIn('@roles-matrix-hint-posts-create-text', __('socialhq_roles.permissions.posts.create.hint'))
        ->assertNoJavaScriptErrors();
});

test('role choices move with the arrow keys, as radios do', function () {
    [$owner] = rolesClarityCompany();
    $this->actingAs($owner);

    $page = visit(route('app.members'));
    waitFor($page, '@invite-member-button');
    $page->click('@invite-member-button');
    waitFor($page, '@role-choice-editor');
    waitForState($page, '@role-choice-editor', "element.getAttribute('aria-checked') === 'true' && element.tabIndex === 0");

    $page->keys('@role-choice-editor', 'ArrowDown');
    waitForState($page, '@role-choice-editor', "element.getAttribute('aria-checked') === 'false' && element.tabIndex === -1");
    waitForCondition($page, "document.activeElement?.getAttribute('role') === 'radio' && document.activeElement?.getAttribute('aria-checked') === 'true'");
    $page->assertNoJavaScriptErrors();
});

test('the "you don\'t have access" page names the account owner', function () {
    [, $workspace, $roles] = rolesClarityCompany();
    $this->actingAs(rolesClarityMember($workspace, $roles['viewer'], 'Kiran Lama'));

    $page = visit(route('socialhq.roles.index'));
    waitFor($page, '@socialhq-error-403');
    $page->assertSeeIn('@socialhq-error-description', 'Sita Maharjan')
        ->assertNoJavaScriptErrors();
});
