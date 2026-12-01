<?php

declare(strict_types=1);

use App\Mail\WorkspaceInvite as WorkspaceInviteMail;
use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessEvent;
use App\SocialHq\Access\AccessEventAction;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;

/*
 * Roles audit 2026-12-01, R-1 (S5, BE-1): an invite opens by a secret of its
 * own, sent only in the invite email; the Members page shows nothing usable as
 * a link, and invites above the viewer's access come without an id or action.
 * Invites last 14 days; "Resend" gives a new secret and date.
 */

beforeEach(function () {
    Mail::fake();
    $this->withoutMiddleware(ThrottleRequests::class);

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
    $this->workspace->members()->attach($this->owner->id, Roles::membershipColumns($this->roles['admin']));
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->owner = $this->owner->fresh();

    // A team lead: every permission but webhooks, so below Admin.
    $teamLead = Role::factory()->withPermissions(array_values(array_diff(Permission::all(), [Permission::WebhooksManage])))
        ->create(['account_id' => $this->workspace->account_id, 'name' => 'Team lead']);
    $this->lead = workspaceMember($this->workspace, 'approval');
    Roles::assign($this->workspace, $this->lead->id, $teamLead);
    $this->lead = $this->lead->fresh();
});

/**
 * The invite email as sent: its link is the only place the secret is.
 */
function inviteLinkTestSentUrl(string $email): string
{
    $sent = null;

    Mail::assertQueued(WorkspaceInviteMail::class, function (WorkspaceInviteMail $mail) use ($email, &$sent): bool {
        if ($mail->invite->email !== $email) {
            return false;
        }

        $sent = $mail->content()->with['url'];

        return true;
    });

    return (string) $sent;
}

test('a team lead can’t turn a pending Admin invite into an Admin account (S5)', function () {
    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'newboss@company.test', 'role_id' => $this->roles['admin']->id])
        ->assertSessionHasNoErrors();
    $invite = Invite::query()->where('email', 'newboss@company.test')->sole();

    // The lead opens Members: the Admin invite is listed without its id or any secret.
    auth()->forgetGuards();
    $page = $this->actingAs($this->lead)->get(route('app.members'));
    $props = $page->viewData('page')['props'];
    $row = collect($props['invites'])->firstWhere('email', 'newboss@company.test');
    $pageJson = json_encode($props);

    // Whatever the page offers as a code, else the id itself (as if guessed or seen elsewhere).
    $code = $row['id'] ?? $row['token'] ?? $invite->id;

    // Signs up as the invited address with it, accepts, and tries to raise their real account.
    auth()->logout();
    auth()->forgetGuards();
    $this->post(route('register.store'), [
        'name' => 'Not the boss',
        'email' => 'newboss@company.test',
        'password' => strongPassword(),
        'password_confirmation' => strongPassword(),
        'invite' => $code,
        'locale' => 'en',
    ]);
    $taker = User::query()->where('email', 'newboss@company.test')->first();

    if ($taker !== null) {
        auth()->forgetGuards();
        $this->actingAs($taker)->post(route('app.invites.accept', ['invite' => $code]));
        auth()->forgetGuards();
        $this->actingAs($taker->fresh())->put(route('app.members.update', $this->lead->id), ['role_id' => $this->roles['admin']->id]);
    }

    expect(WorkspaceAccess::of($this->lead->fresh(), $this->workspace)->role?->id)->not->toBe($this->roles['admin']->id)
        ->and($taker === null || ! $this->workspace->members()->whereKey($taker->id)->exists())->toBeTrue()
        ->and($taker?->email_verified_at)->toBeNull()
        ->and($invite->fresh()->accepted_at)->toBeNull()
        ->and($row['id'])->toBeNull()
        ->and($row['manageable'])->toBeFalse()
        ->and($pageJson)->not->toContain($invite->id)
        ->and($pageJson)->not->toContain((string) $invite->token_hash);
});

test('the real invitee still joins through the emailed link, with the email confirmed', function () {
    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'newboss@company.test', 'role_id' => $this->roles['admin']->id])
        ->assertSessionHasNoErrors();
    $url = inviteLinkTestSentUrl('newboss@company.test');
    $token = basename($url);
    $invite = Invite::query()->where('email', 'newboss@company.test')->sole();

    expect($url)->toBe(route('app.invites.show', ['invite' => $token]))
        ->and($token)->not->toBe($invite->id)
        ->and($invite->token_hash)->toBe(Invite::hashToken($token));

    auth()->logout();
    auth()->forgetGuards();
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('state', 'open')->where('invite.token', $token));
    $this->post(route('register.store'), [
        'name' => 'The boss',
        'email' => 'newboss@company.test',
        'password' => strongPassword(),
        'password_confirmation' => strongPassword(),
        'invite' => $token,
        'locale' => 'en',
    ])->assertRedirect($url);

    $boss = User::query()->where('email', 'newboss@company.test')->sole();
    $this->actingAs($boss)->post(route('app.invites.accept', ['invite' => $token]))->assertRedirect();

    expect($boss->fresh()->email_verified_at)->not->toBeNull()
        ->and(WorkspaceAccess::of($boss->fresh(), $this->workspace)->role?->id)->toBe($this->roles['admin']->id);
});

test('signing up with an invite’s id instead of its secret is not an invite sign-up', function () {
    config(['socialhq.companies.requests' => false]);
    $invite = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'pat@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);

    // Self-hosted with sign-up closed: without a real invite, there is no register page at all.
    $this->get(route('register', ['invite' => $invite->id]))->assertNotFound();
    $this->post(route('register.store'), [
        'name' => 'Pat',
        'email' => 'pat@company.test',
        'password' => strongPassword(),
        'password_confirmation' => strongPassword(),
        'invite' => $invite->id,
        'locale' => 'en',
    ])->assertNotFound();

    expect(User::query()->where('email', 'pat@company.test')->exists())->toBeFalse();
});

test('the Members page lists invites the viewer may handle with their id and expiry, and nothing else of them', function () {
    $invite = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'writer@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);

    $this->actingAs($this->lead)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page
            ->where('invites.0', [
                'id' => $invite->id,
                'email' => 'writer@company.test',
                'role' => ['id' => $this->roles['editor']->id, 'key' => 'editor', 'name' => 'Editor'],
                'invited_by' => $this->owner->name,
                'expires_at' => $invite->expires_at->toIso8601ZuluString(),
                'expired' => false,
                'manageable' => true,
            ]));
});

test('a role-less invite from before roles counts as the role its flags give, so a team lead can’t touch an admin one', function () {
    $legacy = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'old-admin@company.test',
        'workspaces' => [$this->workspace->id],
        'is_admin' => true,
    ]);

    $this->actingAs($this->lead)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page->where('invites.0.id', null)->where('invites.0.manageable', false)->where('invites.0.role.key', 'admin'));
    $this->actingAs($this->lead)->put(route('app.invites.update', $legacy), ['role_id' => $this->roles['viewer']->id])
        ->assertSessionHasErrors('role_id');
    $this->actingAs($this->lead)->delete(route('app.invites.destroy', $legacy))
        ->assertSessionHasErrors('invite');

    expect($legacy->fresh())->not->toBeNull()->and($legacy->fresh()->shq_role_id)->toBeNull();
});

test('an invite expires after 14 days, and Resend gives it a new link and 14 more days', function () {
    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'late@company.test', 'role_id' => $this->roles['editor']->id]);
    $oldUrl = inviteLinkTestSentUrl('late@company.test');
    $invite = Invite::query()->where('email', 'late@company.test')->sole();

    $this->travel(Invite::LIFETIME_DAYS + 1)->days();

    $this->get($oldUrl)->assertInertia(fn ($page) => $page->where('state', 'expired')->where('inviter', $this->owner->name));
    $this->actingAs($this->owner)->get(route('app.members'))
        ->assertInertia(fn ($page) => $page->where('invites.0.expired', true));

    Mail::fake();
    $this->actingAs($this->owner)->post(route('socialhq.invites.resend', $invite->id))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('flash.banner', __('socialhq_members.invites.resent', ['email' => 'late@company.test', 'days' => 14]));
    $newUrl = inviteLinkTestSentUrl('late@company.test');

    expect($newUrl)->not->toBe($oldUrl)
        ->and($invite->fresh()->isOpen())->toBeTrue()
        ->and($invite->fresh()->expires_at->isSameDay(now()->addDays(Invite::LIFETIME_DAYS)))->toBeTrue()
        ->and(AccessEvent::query()->where('action', AccessEventAction::InviteResent)->sole()->data)
        ->toMatchArray(['email' => 'late@company.test', 'role' => 'Editor', 'was_expired' => true]);

    auth()->logout();
    auth()->forgetGuards();
    $this->get($oldUrl)->assertInertia(fn ($page) => $page->where('state', 'unknown'));
    $this->get($newUrl)->assertInertia(fn ($page) => $page->where('state', 'open'));
});

test('only someone who could have sent an invite resends it', function () {
    $adminInvite = Invite::factory()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'boss@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['admin']),
    ]);
    $hash = $adminInvite->token_hash;
    $editor = workspaceMember($this->workspace, 'approval');
    Roles::assign($this->workspace, $editor->id, $this->roles['editor']);

    $this->actingAs($this->lead)->post(route('socialhq.invites.resend', $adminInvite->id))->assertSessionHasErrors('invite');
    $this->actingAs($editor->fresh())->post(route('socialhq.invites.resend', $adminInvite->id))->assertForbidden();

    Mail::assertNothingQueued();
    expect($adminInvite->fresh()->token_hash)->toBe($hash);
});

test('inviting an address whose invite here expired replaces it', function () {
    $expired = Invite::factory()->expired()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'again@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);

    $this->actingAs($this->owner)
        ->post(route('app.invites.store'), ['email' => 'again@company.test', 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();

    expect(Invite::query()->whereKey($expired->id)->exists())->toBeFalse()
        ->and(Invite::query()->where('email', 'again@company.test')->sole()->shq_role_id)->toBe($this->roles['viewer']->id);
});

test('pending invites from before get a secret nobody holds and 14 more days; accepted ones are left alone', function () {
    $migration = require collect(glob(database_path('migrations/socialhq/*_add_token_and_expiry_to_invites_table.php')))->sole();
    $migration->down();

    $pending = Invite::query()->forceCreate([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'waiting@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);
    $accepted = Invite::query()->forceCreate([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'joined@company.test',
        'workspaces' => [$this->workspace->id],
        'accepted_at' => now(),
    ]);

    $migration->up();

    $pending = $pending->fresh();
    $accepted = $accepted->fresh();

    expect($pending->token_hash)->toHaveLength(64)
        ->and($pending->expires_at->isSameDay(now()->addDays(14)))->toBeTrue()
        ->and($pending->isOpen())->toBeTrue()
        ->and($accepted->token_hash)->toBeNull()
        ->and($accepted->expires_at)->toBeNull();

    // The old link (the id) opens nothing.
    $this->get(route('app.invites.show', ['invite' => $pending->id]))->assertInertia(fn ($page) => $page->where('state', 'unknown'));
});

test('an expired invite above the inviter’s access isn’t replaced by a new invite; one they could cancel is, and logged', function () {
    $boss = Invite::factory()->expired()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'boss@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['admin']),
    ]);

    $this->actingAs($this->lead)
        ->post(route('app.invites.store'), ['email' => 'boss@company.test', 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasErrors('email');

    expect($boss->fresh())->not->toBeNull()
        ->and($boss->fresh()->shq_role_id)->toBe($this->roles['admin']->id);

    $writer = Invite::factory()->expired()->create([
        'account_id' => $this->workspace->account_id,
        'invited_by' => $this->owner->id,
        'email' => 'writer@company.test',
        'workspaces' => [$this->workspace->id],
        ...Roles::membershipColumns($this->roles['editor']),
    ]);

    $this->actingAs($this->lead)
        ->post(route('app.invites.store'), ['email' => 'writer@company.test', 'role_id' => $this->roles['viewer']->id])
        ->assertSessionHasNoErrors();

    expect($writer->fresh())->toBeNull()
        ->and(Invite::query()->where('email', 'writer@company.test')->sole()->shq_role_id)->toBe($this->roles['viewer']->id)
        ->and(AccessEvent::query()->where('action', AccessEventAction::InviteCancelled)->where('data->email', 'writer@company.test')->exists())->toBeTrue();
});
