<?php

declare(strict_types=1);

namespace App\Actions\Invite;

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessLog;
use App\SocialHq\Access\Roles;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Members\InviteAccess;
use Illuminate\Support\Collection;

class AttachInviteWorkspaces
{
    /**
     * @param  Collection<int, Workspace>  $workspaces
     * @return int how many workspaces the user joined (Social HQ)
     */
    public static function execute(User $user, Invite $invite, Collection $workspaces): int
    {
        $joined = 0;

        foreach ($workspaces as $workspace) {
            $alreadyMember = $workspace->members()
                ->where('users.id', $user->id)
                ->exists();

            if (! $alreadyMember) {
                // Social HQ: the invite's role, or the built-in role matching its flags; the access history notes the join (R-27).
                $role = InviteAccess::roleOf($invite);
                $workspace->members()->attach($user->id, Roles::membershipColumns($role));
                WorkspaceAccess::forget();
                AccessLog::inviteAccepted($workspace, $user, $role, $invite->email);
                $joined++;
            }

            // Accept often switches account_id while an old personal workspace is
            // still current — always land on a workspace of the invite account.
            if (! self::currentWorkspaceBelongsToAccount($user)) {
                $user->update(['current_workspace_id' => $workspace->id]);
                $user->refresh();
            }
        }

        return $joined;
    }

    public static function currentWorkspaceBelongsToAccount(User $user): bool
    {
        if (! $user->current_workspace_id || ! $user->account_id) {
            return false;
        }

        return $user->workspaces()
            ->where('workspaces.id', $user->current_workspace_id)
            ->where('workspaces.account_id', $user->account_id)
            ->exists();
    }
}
