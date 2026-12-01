<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

use App\Models\Workspace;

/**
 * The sentence a refusal ends with: who can change the person's role. Only
 * the account owner changes roles, so a refusal names them (roles audit
 * UX-10, UX-23): "Sita Maharjan, the account owner, can change your role."
 */
final class WhoChangesRoles
{
    /**
     * For the workspace's company; without a workspace, the signed-in
     * person's current one (one login belongs to one company).
     */
    public static function sentence(?Workspace $workspace = null): string
    {
        $workspace ??= auth()->user()?->currentWorkspace;
        $name = $workspace?->account?->owner?->name;

        return filled($name)
            ? __('socialhq_roles.denied.who', ['owner' => $name])
            : __('socialhq_roles.denied.who_unnamed');
    }
}
