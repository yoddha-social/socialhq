<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\BuiltInRole;
use App\SocialHq\Access\MemberRoles;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use Illuminate\Support\Collection;

/**
 * Who may see and handle a pending invite on Settings › Members (roles audit
 * 2026-12-01, R-1). Only someone who could have sent it: they manage members
 * in every workspace it is for, and may give the role it joins with. Anyone
 * else sees the row without its id or any action.
 */
final class InviteAccess
{
    /**
     * The role the invite joins with, as AttachInviteWorkspaces gives it: an
     * invite from before roles by its flags, one whose role isn't in the
     * company as Viewer.
     *
     * @param  Collection<string, Role>|null  $roles  the company's roles by id, when the caller has them
     */
    public static function roleOf(Invite $invite, ?Collection $roles = null): Role
    {
        if ($invite->shq_role_id === null) {
            return Roles::forFlags($invite->account_id, (bool) $invite->is_admin, (bool) $invite->requires_approval);
        }

        $role = $roles !== null
            ? $roles->get($invite->shq_role_id)
            : Role::query()->forAccount($invite->account_id)->find($invite->shq_role_id);

        return $role ?? Roles::builtIn($invite->account_id, BuiltInRole::Viewer);
    }

    /**
     * @param  Collection<string, Role>|null  $roles
     */
    public static function mayManage(User $actor, Workspace $workspace, Invite $invite, ?Collection $roles = null): bool
    {
        $workspaceIds = collect($invite->workspaces ?? [])->filter()->values();

        if ($workspaceIds->isEmpty()) {
            return false;
        }

        $managesEvery = Workspace::query()->whereKey($workspaceIds->all())->get()
            ->every(fn (Workspace $listed): bool => $actor->can('manageTeam', $listed));

        return $managesEvery && MemberRoles::mayAssign($actor, $workspace, self::roleOf($invite, $roles));
    }
}
