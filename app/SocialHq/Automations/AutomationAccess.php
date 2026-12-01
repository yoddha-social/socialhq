<?php

declare(strict_types=1);

namespace App\SocialHq\Automations;

use App\Enums\Repurpose\PauseReason;
use App\Enums\Repurpose\Status;
use App\Models\Post;
use App\Models\Repurpose;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Notices\Notices;
use App\Support\Repurpose\RepurposeTransition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Automations run on their creator's access (roles audit 2026-12-01, R-20):
 * a repurpose while its creator is a member whose role has "Manage
 * repurposes", a repeating post while its author is a member whose role has
 * "Publish without approval", or whose series an approver approved (the
 * approval covers the series, and is carried to each copy). Otherwise posts
 * would go out under rules nobody chose.
 *
 * When that stops holding, the automation pauses and everyone who manages
 * members in the workspace gets a notice in the bell:
 *
 * - a repurpose pauses (PauseReason::CreatorAccess) as soon as its creator's
 *   role changes or they leave, and again whenever it would read its source or
 *   make posts; whoever resumes it becomes its creator (ResumeRepurpose);
 * - a repeating post's next copy is saved as a draft at its time, rule
 *   included (ScheduleNextOccurrence): it goes out once someone schedules it,
 *   and the series carries on by itself once its author may publish again.
 */
final class AutomationAccess
{
    /** The creator left the workspace, or their account is gone. */
    public const string REMOVED = 'removed';

    /** The creator's role no longer has the switch the automation needs. */
    public const string ROLE = 'role';

    /**
     * Why the repurpose's creator may no longer run it, or null when they may.
     *
     * @return self::REMOVED|self::ROLE|null
     */
    public static function repurposeRefusal(Repurpose $repurpose): ?string
    {
        return self::refusal($repurpose->user, $repurpose->workspace, Permission::RepurposeManage);
    }

    /**
     * Why a repeating post's series may no longer schedule itself, or null.
     * An approved series goes on while its author is a member: someone who
     * approves posts chose it.
     *
     * @return self::REMOVED|self::ROLE|null
     */
    public static function repeatRefusal(Post $post): ?string
    {
        $refusal = self::refusal($post->user, $post->workspace, Permission::PostsPublish);

        return $refusal === self::ROLE && $post->approved_by !== null ? null : $refusal;
    }

    /**
     * Whether the repurpose's creator may no longer run it; then it is paused
     * (when still active) and who manages members is told.
     */
    public static function pauseIfRefused(Repurpose $repurpose): bool
    {
        $reason = self::repurposeRefusal($repurpose);

        if ($reason === null) {
            return false;
        }

        self::pauseRepurpose($repurpose, $reason);

        return true;
    }

    /**
     * Pauses an active repurpose whose creator may no longer run it, and tells
     * who manages members. False when it was not active any more.
     *
     * @param  self::REMOVED|self::ROLE  $reason
     */
    public static function pauseRepurpose(Repurpose $repurpose, string $reason): bool
    {
        $paused = RepurposeTransition::applyIfPossible(
            $repurpose,
            [Status::Active],
            fn (Repurpose $locked) => $locked->update(['status' => Status::Paused, 'paused_reason' => PauseReason::CreatorAccess]),
        );

        if ($paused === null) {
            return false;
        }

        foreach (self::managers($repurpose->workspace) as $manager) {
            Notices::automationPaused($manager, $repurpose->workspace, [
                'automation' => 'repurpose',
                'reason' => $reason,
                'creator' => (string) $repurpose->user?->name,
                'repurpose_id' => $repurpose->id,
            ]);
        }

        return true;
    }

    /**
     * Tells who manages members that a repeating post's next copy waits in
     * drafts (ScheduleNextOccurrence made it).
     *
     * @param  self::REMOVED|self::ROLE  $reason
     */
    public static function repeatPaused(Post $series, Post $nextCopy, string $reason): void
    {
        $creator = (string) $series->user?->name;

        // The copy is made while its post settles: tell once that is committed.
        DB::afterCommit(function () use ($nextCopy, $reason, $creator): void {
            foreach (self::managers($nextCopy->workspace) as $manager) {
                Notices::automationPaused($manager, $nextCopy->workspace, [
                    'automation' => 'repeat',
                    'reason' => $reason,
                    'creator' => $creator,
                ], $nextCopy);
            }
        });
    }

    /**
     * After someone's role changed in the workspace or they left it: pause
     * their repurposes there that they may no longer run. The repurposes are
     * picked now (a member removed may lose their account in the same
     * transaction) and checked once the change is committed.
     */
    public static function afterAccessChange(Workspace $workspace, string $userId): void
    {
        WorkspaceAccess::forget();

        self::checkOnceCommitted(Repurpose::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $userId)
            ->where('status', Status::Active)
            ->pluck('id')
            ->all());
    }

    /**
     * After a role's switches changed (or its people moved to it): pause the
     * repurposes of everyone holding it that they may no longer run.
     */
    public static function afterRoleChange(Role $role): void
    {
        WorkspaceAccess::forget();

        self::checkOnceCommitted(Repurpose::query()
            ->where('status', Status::Active)
            ->whereExists(fn (Builder $membership) => $membership->from('user_workspace')
                ->whereColumn('user_workspace.user_id', 'repurposes.user_id')
                ->whereColumn('user_workspace.workspace_id', 'repurposes.workspace_id')
                ->where('user_workspace.shq_role_id', $role->id))
            ->pluck('id')
            ->all());
    }

    /**
     * @param  list<string>  $repurposeIds
     */
    private static function checkOnceCommitted(array $repurposeIds): void
    {
        if ($repurposeIds === []) {
            return;
        }

        DB::afterCommit(function () use ($repurposeIds): void {
            WorkspaceAccess::forget();

            self::pauseRefused(Repurpose::query()->with(['user', 'workspace'])->whereKey($repurposeIds)->get());
        });
    }

    /**
     * @param  Collection<int, Repurpose>  $repurposes
     */
    private static function pauseRefused(Collection $repurposes): void
    {
        $repurposes->each(self::pauseIfRefused(...));
    }

    /**
     * @return self::REMOVED|self::ROLE|null
     */
    private static function refusal(?User $creator, Workspace $workspace, string $permission): ?string
    {
        if ($creator === null) {
            return self::REMOVED;
        }

        $access = WorkspaceAccess::of($creator, $workspace);

        if (! $access->isMember) {
            return self::REMOVED;
        }

        return $access->allows($permission) ? null : self::ROLE;
    }

    /**
     * Everyone who manages members in the workspace, the account owner included.
     *
     * @return Collection<int, User>
     */
    private static function managers(Workspace $workspace): Collection
    {
        $roles = Role::query()->forAccount($workspace->account_id)->get()->keyBy('id');
        $managers = $workspace->members()
            ->with('account')
            ->get()
            ->filter(fn (User $member): bool => WorkspaceAccess::through($member, $workspace, $member->pivot, $roles)->allows(Permission::TeamManage));
        $owner = $workspace->account?->owner;

        if ($owner !== null && ! $managers->contains('id', $owner->id)) {
            $managers->push($owner);
        }

        return $managers->values();
    }
}
