<?php

declare(strict_types=1);

namespace App\SocialHq\Plan;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\WhoChangesRoles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Approval\ApprovalRules;
use App\SocialHq\Production\Brief;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who may do what in the planning layer (plans, items, copy, briefs, events),
 * from the person's role (App\SocialHq\Access):
 *
 * - every member reads planning (PlanWork::View);
 * - "Manage the plan" changes the plan and any item, and assigns work;
 * - "Write copy" writes the copy of the items the person owns, or of any item
 *   with "Manage the plan";
 * - "Work on creatives" works on the briefs assigned to the person, or on any
 *   brief with "Manage the plan";
 * - "Approve plan work" approves a plan, copy, a final creative or an event
 *   date, never through an agent;
 * - "Comment" writes on an item's thread;
 * - "Edit brand knowledge" changes the brand's planning settings.
 *
 * An unassigned item (no owner) or brief (no assignee) is worked on by plan
 * managers only, until one of them assigns it (owner decision 2026-11-27).
 */
final class PlanAccess
{
    public static function canView(User $user, Workspace $workspace): bool
    {
        return WorkspaceAccess::of($user, $workspace)->isMember;
    }

    public static function canManage(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::PlanManage);
    }

    /**
     * Whether the person writes copy anywhere in the workspace (on their own
     * items at least).
     */
    public static function canWriteCopy(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::PlanCopy);
    }

    /**
     * Whether the person works on creatives anywhere in the workspace (on the
     * briefs assigned to them at least).
     */
    public static function canWorkOnCreatives(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::PlanCreative);
    }

    /**
     * Any planning work at all: managing, copy or creatives.
     */
    public static function canWork(User $user, Workspace $workspace): bool
    {
        $access = WorkspaceAccess::of($user, $workspace);

        return $access->allows(Permission::PlanManage) || $access->allows(Permission::PlanCopy) || $access->allows(Permission::PlanCreative);
    }

    public static function canApprove(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::PlanApprove) && ! ApprovalRules::actsAsAgent($user);
    }

    public static function canComment(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::Comment);
    }

    /**
     * "Write copy" on this item: any item with "Manage the plan", else the
     * items the person owns.
     */
    public static function mayWriteCopyOn(User $user, PlanItem $item): bool
    {
        $workspace = self::workspaceOf($item);

        if ($workspace === null || ! self::canWriteCopy($user, $workspace)) {
            return false;
        }

        return self::canManage($user, $workspace) || ($item->owner_id !== null && $item->owner_id === $user->id);
    }

    /**
     * "Work on creatives" on this item's brief: any brief with "Manage the
     * plan", else the brief assigned to the person.
     */
    public static function mayWorkOnCreativeOf(User $user, PlanItem $item): bool
    {
        $workspace = self::workspaceOf($item);

        if ($workspace === null || ! self::canWorkOnCreatives($user, $workspace)) {
            return false;
        }

        $assigneeId = $item->relationLoaded('brief')
            ? $item->brief?->assignee_id
            : Brief::query()->where('item_id', $item->id)->value('assignee_id');

        return self::canManage($user, $workspace) || ($assigneeId !== null && $assigneeId === $user->id);
    }

    /**
     * Whether the person may do this work on this item.
     */
    public static function allowsOn(User $user, PlanItem $item, PlanWork $work): bool
    {
        $workspace = self::workspaceOf($item);

        if ($workspace === null) {
            return false;
        }

        return match ($work) {
            PlanWork::Copy => self::mayWriteCopyOn($user, $item),
            PlanWork::Creative => self::mayWorkOnCreativeOf($user, $item),
            default => self::allows($user, $workspace, $work),
        };
    }

    /**
     * Whether the person may do this work in the workspace. For Copy and
     * Creative it answers "somewhere"; on an item use allowsOn().
     */
    public static function allows(User $user, Workspace $workspace, PlanWork $work): bool
    {
        return match ($work) {
            PlanWork::View => self::canView($user, $workspace),
            PlanWork::Manage => self::canManage($user, $workspace),
            PlanWork::Copy => self::canWriteCopy($user, $workspace),
            PlanWork::Creative => self::canWorkOnCreatives($user, $workspace),
            PlanWork::Approve => self::canApprove($user, $workspace),
            PlanWork::Comment => self::canComment($user, $workspace),
        };
    }

    /**
     * Dates shared by every brand of the account (festivals, holidays, the
     * official list) change for all brands at once, so only the account owner
     * or someone who approves in every brand may add, edit, confirm or delete
     * them. Brand-only dates follow canApprove.
     */
    public static function canManageSharedEvents(User $user, Workspace $workspace): bool
    {
        // Once per request: a page asks twice (its abilities and its own checks), and it checks every brand.
        return once(function () use ($user, $workspace): bool {
            if ($user->ownsAccountOf($workspace)) {
                return true;
            }

            $workspaces = Workspace::query()->where('account_id', $workspace->account_id)->get();

            return $workspaces->isNotEmpty() && $workspaces->every(fn (Workspace $brand): bool => self::canApprove($user, $brand));
        });
    }

    public static function canManageBrand(User $user, Workspace $workspace): bool
    {
        return $user->hasPermissionIn($workspace, Permission::BrandEdit);
    }

    /**
     * The request's current workspace, after checking the user may do this
     * work in it (reading, by default).
     */
    public static function workspace(Request $request, PlanWork $work = PlanWork::View): Workspace
    {
        $user = $request->user();
        $workspace = $user?->currentWorkspace;

        abort_if($workspace === null, Response::HTTP_NOT_FOUND);
        abort_unless(self::allows($user, $workspace, $work), Response::HTTP_FORBIDDEN, self::refusal($work, $workspace));

        return $workspace;
    }

    /**
     * An item of the request's current workspace, after checking the user may
     * do this work on it; an item of any other workspace is not found.
     */
    public static function item(Request $request, int $item, PlanWork $work = PlanWork::View): PlanItem
    {
        $found = self::findItem(self::workspace($request), $item);

        abort_unless(self::allowsOn($request->user(), $found, $work), Response::HTTP_FORBIDDEN, self::refusalOn($request->user(), $found, $work));

        return $found;
    }

    /**
     * An item of this workspace, with its plan; any other is not found. The
     * one lookup of an item by id (controllers through item(), requests
     * directly).
     */
    public static function findItem(Workspace $workspace, int $item): PlanItem
    {
        $found = PlanItem::query()->with(['plan', 'brief'])->where('workspace_id', $workspace->id)->findOrFail($item);
        $found->setRelation('workspace', $workspace);

        return $found;
    }

    /**
     * The item's workspace, without a lazy load when it is already known.
     */
    private static function workspaceOf(PlanItem $item): ?Workspace
    {
        return $item->relationLoaded('workspace') ? $item->workspace : Workspace::query()->find($item->workspace_id);
    }

    /**
     * What the person is told when their role refuses this work: what is
     * missing and who can change it, the account owner by name (roles audit
     * UX-10). Without a workspace, the signed-in person's current one.
     */
    public static function refusal(PlanWork $work, ?Workspace $workspace = null): string
    {
        return __("socialhq_roles.denied.plan.{$work->value}", ['who' => WhoChangesRoles::sentence($workspace)]);
    }

    /**
     * What the person is told when this work on this item is refused. Copy
     * and creatives have two reasons (roles audit UX-10): the role doesn't
     * do that work at all, or it does but the item isn't the person's (an
     * item they don't own, a brief not assigned to them).
     */
    public static function refusalOn(User $user, PlanItem $item, PlanWork $work): string
    {
        $workspace = self::workspaceOf($item);

        if (in_array($work, [PlanWork::Copy, PlanWork::Creative], true) && $workspace !== null && self::allows($user, $workspace, $work)) {
            return __("socialhq_roles.denied.plan.{$work->value}_not_assigned");
        }

        return self::refusal($work, $workspace);
    }

    /**
     * What the pages need to show or hide actions.
     *
     * @return array{canView: bool, canWork: bool, canManage: bool, canWriteCopy: bool, canWorkOnCreatives: bool, canApprove: bool, canComment: bool, canManageBrand: bool, canManageSharedEvents: bool}
     */
    public static function abilities(User $user, Workspace $workspace): array
    {
        $access = WorkspaceAccess::of($user, $workspace);
        $canApprove = $access->allows(Permission::PlanApprove) && ! ApprovalRules::actsAsAgent($user);

        return [
            'canView' => $access->isMember,
            'canWork' => $access->allows(Permission::PlanManage) || $access->allows(Permission::PlanCopy) || $access->allows(Permission::PlanCreative),
            'canManage' => $access->allows(Permission::PlanManage),
            'canWriteCopy' => $access->allows(Permission::PlanCopy),
            'canWorkOnCreatives' => $access->allows(Permission::PlanCreative),
            'canApprove' => $canApprove,
            'canComment' => $access->allows(Permission::Comment),
            'canManageBrand' => $access->allows(Permission::BrandEdit),
            'canManageSharedEvents' => $canApprove && self::canManageSharedEvents($user, $workspace),
        ];
    }

    /**
     * What the item page needs for this item: whether the person may write
     * its copy, work on its creative and create its post.
     *
     * @return array{canEditCopy: bool, canEditCreative: bool, canCreatePost: bool}
     */
    public static function itemAbilities(User $user, PlanItem $item): array
    {
        $canEditCopy = self::mayWriteCopyOn($user, $item);
        $workspace = self::workspaceOf($item);

        return [
            'canEditCopy' => $canEditCopy,
            'canEditCreative' => self::mayWorkOnCreativeOf($user, $item),
            'canCreatePost' => $canEditCopy && $workspace !== null && $user->can('createPost', $workspace),
        ];
    }
}
