<?php

declare(strict_types=1);

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessEvent;
use App\SocialHq\Access\AccessEventAction;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Notices\Notice;
use App\SocialHq\Notices\NoticeKind;
use App\SocialHq\Signup\AccessRequests;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;

/*
 * Roles audit 2026-12-01, R-7 (S6, BE-5, RM-1): one person in two workspaces
 * of the company, "Editor here, Manager there". A second invite works, and
 * "Add from your team" adds a teammate at once.
 */

beforeEach(function () {
    Mail::fake();

    $this->owner = User::factory()->create();
    $this->brandA = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Café']);
    $this->brandB = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id, 'name' => 'Himal Brew Bakery']);
    $this->roles = Roles::ensureBuiltIns($this->owner->account_id);

    foreach ([$this->brandA, $this->brandB] as $brand) {
        $brand->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    }

    $this->owner->update(['current_workspace_id' => $this->brandB->id]);
    $this->owner = $this->owner->fresh();
});

function secondWorkspaceMember(Workspace $workspace, Role $role, array $attributes = []): User
{
    $member = workspaceMember($workspace, 'approval', $attributes);
    Roles::assign($workspace, $member->id, $role);

    return $member->fresh();
}

test('someone who joined one workspace by invite is invited to another and joins it with its own role', function () {
    $pat = secondWorkspaceMember($this->brandA, $this->roles['editor'], ['email' => 'pat@company.test']);
    Invite::factory()->create([
        'account_id' => $this->owner->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'pat@company.test',
        'workspaces' => [$this->brandA->id],
        ...Roles::membershipColumns($this->roles['editor']),
        'accepted_at' => now(),
    ]);

    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'pat@company.test', 'role_id' => $this->roles['manager']->id])
        ->assertSessionHasNoErrors();

    // The emailed secret is out of reach here; a new one stands in for it.
    $invite = Invite::query()->where('email', 'pat@company.test')->whereNull('accepted_at')->sole();
    $token = $invite->issueToken();
    $invite->save();

    $this->actingAs($pat)->post(route('app.invites.accept', ['invite' => $token]))
        ->assertSessionHas('flash.banner', __('settings.members.flash.invite_accepted'));

    expect(WorkspaceAccess::of($pat->fresh(), $this->brandA)->role?->id)->toBe($this->roles['editor']->id)
        ->and(WorkspaceAccess::of($pat->fresh(), $this->brandB)->role?->id)->toBe($this->roles['manager']->id);
});

test('someone with an invite waiting in one workspace is invited to another', function () {
    $this->owner->update(['current_workspace_id' => $this->brandA->id]);
    $this->actingAs($this->owner->fresh())
        ->post(route('app.invites.store'), ['email' => 'sam@company.test', 'role_id' => $this->roles['editor']->id])
        ->assertSessionHasNoErrors();

    $this->owner->update(['current_workspace_id' => $this->brandB->id]);
    $this->actingAs($this->owner->fresh())
        ->post(route('app.invites.store'), ['email' => 'sam@company.test', 'role_id' => $this->roles['manager']->id])
        ->assertSessionHasNoErrors();

    expect(Invite::query()->where('email', 'sam@company.test')->whereNull('accepted_at')->count())->toBe(2);
});

test('a second invite for the same address in the same workspace is refused plainly', function () {
    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'sam@company.test', 'role_id' => $this->roles['editor']->id])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'SAM@company.test', 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasErrors(['email' => __('settings.members.errors.invite_exists')]);

    expect(Invite::query()->where('email', 'sam@company.test')->count())->toBe(1);
});

test('the database holds one pending invite per address and workspace', function () {
    $columns = [
        'account_id' => $this->owner->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'sam@company.test',
        'workspaces' => [$this->brandA->id],
    ];
    Invite::factory()->create($columns);

    expect(fn () => Invite::factory()->create($columns))->toThrow(UniqueConstraintViolationException::class);
});

test('Add from your team puts a teammate in this workspace with the role picked, without an invite', function () {
    $pat = secondWorkspaceMember($this->brandA, $this->roles['editor'], ['name' => 'Pat Rai']);

    $this->actingAs($this->owner)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page->has('teammates', 1)->where('teammates.0.id', $pat->id)->where('teammates.0.name', 'Pat Rai'));

    $this->actingAs($this->owner)
        ->post(route('socialhq.members.store'), ['user_id' => $pat->id, 'role_id' => $this->roles['manager']->id])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.banner', __('socialhq_members.add.added', ['name' => 'Pat Rai', 'role' => 'Manager']));

    $notice = Notice::query()->where('user_id', $pat->id)->sole();
    $entry = AccessEvent::query()->where('action', AccessEventAction::MemberAdded)->sole();

    expect(WorkspaceAccess::of($pat->fresh(), $this->brandB)->role?->id)->toBe($this->roles['manager']->id)
        ->and(WorkspaceAccess::of($pat->fresh(), $this->brandA)->role?->id)->toBe($this->roles['editor']->id)
        ->and(Invite::query()->count())->toBe(0)
        ->and($entry->only(['workspace_id', 'member_id', 'actor_id', 'actor_name']))->toBe([
            'workspace_id' => $this->brandB->id,
            'member_id' => $pat->id,
            'actor_id' => $this->owner->id,
            'actor_name' => $this->owner->name,
        ])
        ->and($entry->data)->toMatchArray(['role' => 'Manager'])
        ->and($notice->kind)->toBe(NoticeKind::WorkspaceAdded)
        // Listed where Pat is now, and naming where they were added.
        ->and($notice->workspace_id)->toBe($this->brandA->id)
        ->and($notice->data)->toMatchArray(['workspace' => 'Himal Brew Bakery', 'role' => 'Manager', 'actor' => $this->owner->name]);

    $this->actingAs($this->owner)->get(route('app.members'))->assertInertia(fn ($page) => $page->has('teammates', 0));
});

test('Add from your team gives only a role the person adding may give', function () {
    $teamLead = Role::factory()->withPermissions([Permission::PostsCreate, Permission::PlanCopy, Permission::Comment, Permission::TeamManage])
        ->create(['account_id' => $this->owner->account_id, 'name' => 'Team lead']);
    $lead = secondWorkspaceMember($this->brandB, $teamLead);
    $pat = secondWorkspaceMember($this->brandA, $this->roles['viewer']);

    $this->actingAs($lead)
        ->post(route('socialhq.members.store'), ['user_id' => $pat->id, 'role_id' => $this->roles['manager']->id])
        ->assertSessionHasErrors(['role_id' => __('socialhq_roles.errors.above_your_access')]);
    $this->actingAs($lead)
        ->post(route('socialhq.members.store'), ['user_id' => $pat->id, 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();

    expect(WorkspaceAccess::of($pat->fresh(), $this->brandB)->role?->id)->toBe($this->roles['viewer']->id);
});

test('Add from your team offers and takes only teammates who aren’t here yet', function (string $who) {
    $person = match ($who) {
        'another company' => User::factory()->create(),
        'already here' => secondWorkspaceMember($this->brandB, $this->roles['viewer']),
        'the owner' => $this->owner,
        'waiting for access' => tap(User::factory()->create(['account_id' => $this->owner->account_id]), fn (User $user) => AccessRequests::open($user, $this->owner->account)),
    };

    $this->actingAs($this->owner)
        ->post(route('socialhq.members.store'), ['user_id' => $person->id, 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasErrors(['user_id' => __('socialhq_members.add.not_a_teammate')]);

    $this->actingAs($this->owner)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page->where('teammates', fn ($teammates) => collect($teammates)->doesntContain('id', $person->id)));

    expect(AccessEvent::query()->where('action', AccessEventAction::MemberAdded)->exists())->toBeFalse();
})->with(['another company', 'already here', 'the owner', 'waiting for access']);

test('someone who doesn’t manage members can’t add from the team, and sees no teammates', function () {
    $editor = secondWorkspaceMember($this->brandB, $this->roles['editor']);
    $pat = secondWorkspaceMember($this->brandA, $this->roles['viewer']);

    $this->actingAs($editor)
        ->post(route('socialhq.members.store'), ['user_id' => $pat->id, 'role_id' => $this->roles['viewer']->id])
        ->assertForbidden();

    expect($this->brandB->members()->whereKey($pat->id)->exists())->toBeFalse();
});
