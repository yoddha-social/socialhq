<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\WorkspaceAccess;

/**
 * Removing a member from their last workspace of the company deletes their
 * account (RemoveMember, SettleStrandedMember). Only the account owner or an
 * Admin (every permission in the workspace) does that; anyone else who
 * manages members removes people who stay in another brand (owner decision
 * 2026-12-01, roles security check: two team leads could delete each other).
 */
final class MemberRemoval
{
    public static function deletesAccount(Workspace $workspace, User $member): bool
    {
        return $member->account_id === $workspace->account_id
            && $member->id !== $workspace->account?->owner_id
            && ! $member->workspaces()
                ->where('workspaces.account_id', $workspace->account_id)
                ->whereKeyNot($workspace->id)
                ->exists();
    }

    public static function mayDeleteAccounts(User $actor, Workspace $workspace): bool
    {
        return WorkspaceAccess::of($actor, $workspace)->holdsAll(Permission::all());
    }
}
