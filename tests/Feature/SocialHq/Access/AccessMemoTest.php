<?php

declare(strict_types=1);

use App\Actions\Invite\RemoveMember;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessMemo;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\RoleChanges;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Production\Brief;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Roles audit 2026-12-01, R-28: "what may this person do in this workspace"
 * is read once per request and per job (AccessMemo), and read again after a
 * role or membership changes in it. Outside both, nothing is remembered.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['account_id' => $this->owner->account_id, 'user_id' => $this->owner->id]);
    $this->owner->update(['current_workspace_id' => $this->workspace->id]);
    $this->roles = Roles::ensureBuiltIns($this->workspace->account_id);
});

/**
 * How many times "what may this person do here" went to the database while
 * $work ran: membership reads (with their role) and company-owner checks.
 */
function accessReads(Closure $work): int
{
    $reads = 0;
    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        if (preg_match('/^select "user_workspace"\."is_admin"|"accounts"\."id" = \? and "owner_id" = \?/', $query->sql) === 1) {
            $reads++;
        }
    });

    $work();

    return $reads;
}

test('within a request or a job a person’s access is read once', function () {
    $editor = memberWithRole($this->workspace, 'editor');

    AccessMemo::openJob('job-1');

    try {
        $reads = accessReads(function () use ($editor): void {
            foreach (range(1, 5) as $ignored) {
                WorkspaceAccess::of($editor, $this->workspace);
                $editor->can('createPost', $this->workspace);
                $editor->can('view', $this->workspace);
            }
        });
    } finally {
        AccessMemo::closeJob('job-1');
    }

    expect($reads)->toBe(1);
});

test('outside a request or a job nothing is remembered', function () {
    $editor = memberWithRole($this->workspace, 'editor');

    expect(accessReads(fn () => [WorkspaceAccess::of($editor, $this->workspace), WorkspaceAccess::of($editor, $this->workspace)]))->toBe(2);

    Roles::assign($this->workspace, $editor->id, $this->roles['viewer']);

    expect(WorkspaceAccess::of($editor, $this->workspace)->allows(Permission::PostsCreate))->toBeFalse();
});

test('a role given, a role changed or a member removed in the same request is seen at once', function () {
    $member = memberWithRole($this->workspace, 'editor');
    AccessMemo::openRequest(request());

    try {
        expect(WorkspaceAccess::of($member, $this->workspace)->allows(Permission::PostsCreate))->toBeTrue();

        Roles::assign($this->workspace, $member->id, $this->roles['viewer']);
        expect(WorkspaceAccess::of($member, $this->workspace)->allows(Permission::PostsCreate))->toBeFalse();

        RoleChanges::update($this->roles['viewer'], ['permissions' => [Permission::Comment, Permission::PostsCreate]]);
        expect(WorkspaceAccess::of($member, $this->workspace)->allows(Permission::PostsCreate))->toBeTrue();

        RemoveMember::execute($this->workspace, $member->id);
        expect(WorkspaceAccess::of($member, $this->workspace)->isMember)->toBeFalse();
    } finally {
        AccessMemo::closeRequest(request());
    }
});

test('the plan month and the production board read access a fixed number of times, whatever the team size', function () {
    $people = collect(['manager', 'editor', 'designer', 'viewer', 'approver'])
        ->flatMap(fn (string $role) => [memberWithRole($this->workspace, $role), memberWithRole($this->workspace, $role), memberWithRole($this->workspace, $role)]);
    $manager = $people->first();
    $channel = SocialAccount::factory()->instagram()->create(['workspace_id' => $this->workspace->id]);
    $month = CarbonImmutable::now('UTC')->addMonthNoOverflow()->startOfMonth();
    $plan = ContentPlan::factory()->create(['workspace_id' => $this->workspace->id, 'month' => $month->toDateString()]);
    $items = collect(range(0, 29))->map(fn (int $day) => PlanItem::factory()->for($plan, 'plan')->create(['social_account_id' => $channel->id, 'scheduled_on' => $month->addDays($day % 28)->toDateString()]));
    $items->take(15)->each(fn (PlanItem $item) => Brief::factory()->for($item, 'item')->create());

    $plan = accessReads(fn () => $this->actingAs($manager)->get(route('socialhq.plan.show', $month->format('Y-m')))->assertOk());
    $board = accessReads(fn () => $this->actingAs($this->owner)->get(route('socialhq.plan.production'))->assertOk());

    // One membership read and one owner check per page; before R-28 it was 32 on each (2026-12-01).
    expect($plan)->toBeLessThanOrEqual(2)
        ->and($board)->toBeLessThanOrEqual(2);
});
