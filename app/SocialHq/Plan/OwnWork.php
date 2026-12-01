<?php

declare(strict_types=1);

namespace App\SocialHq\Plan;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefFile;

/**
 * Nobody approves their own plan work: the copy they wrote, a creative round
 * with their files, or a plan they sent for review (or approve without anyone
 * sending it). The account owner and Admins (every permission in the
 * workspace) are exempt, so a small team isn't stuck. Owner decision
 * 2026-12-01, the same rule posts follow (PostPolicy::approve).
 */
final class OwnWork
{
    public static function exempt(User $user, Workspace $workspace): bool
    {
        return WorkspaceAccess::of($user, $workspace)->holdsAll(Permission::all());
    }

    public static function isOwnCopy(ItemVersion $version, User $user): bool
    {
        return $version->created_by === $user->id;
    }

    public static function isOwnCreative(Brief $brief, int $round, User $user): bool
    {
        return BriefFile::query()
            ->where('brief_id', $brief->id)
            ->where('round', $round)
            ->where('uploaded_by', $user->id)
            ->exists();
    }

    /**
     * A plan is the approver's own when they sent it for review, or when
     * nobody did: approving a draft sends and approves it at once.
     */
    public static function isOwnPlan(ContentPlan $plan, User $user): bool
    {
        return $plan->submitted_by === null || $plan->submitted_by === $user->id;
    }

    public static function refusal(): string
    {
        return __('socialhq_roles.denied.plan.approve_own');
    }
}
