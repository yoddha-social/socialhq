<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Permission;
use App\SocialHq\Access\WorkspaceAccess;
use App\SocialHq\Plan\ItemStatus;
use App\SocialHq\Plan\PlanItem;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefStage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The work one person holds in one workspace, shown before their access
 * changes (roles audit 2026-12-01, R-17): changing their role, removing them,
 * or deleting their role. The work stays assigned to them; the dialogs link to
 * it so someone can reassign it.
 *
 * - plan items they own, not dropped, from this month on, with no post yet;
 * - briefs assigned to them that aren't approved;
 * - posts waiting for approval that they asked for;
 * - posts waiting for approval that they could approve (when their role approves posts);
 * - their live API keys for the workspace (MemberApiKeys).
 */
final class MemberWork
{
    /** Items and briefs listed by name, each with a link to reassign it. */
    public const int LISTED = 5;

    /**
     * @return array{
     *     owned_items: int,
     *     assigned_briefs: int,
     *     requested_posts: int,
     *     approvals: int,
     *     api_keys: int,
     *     other_workspaces: int,
     *     items: list<array{id: int, title: string, scheduled_on: string, url: string}>,
     *     briefs: list<array{id: int, title: string, url: string}>,
     *     plan_url: string,
     *     board_url: string,
     * }
     */
    public static function of(Workspace $workspace, User $member): array
    {
        $items = self::ownedItems($workspace, $member);
        $briefs = self::assignedBriefs($workspace, $member);
        $pending = Post::query()->where('workspace_id', $workspace->id)->where('status', PostStatus::PendingApproval);
        $requested = (clone $pending)->approvalRequestedBy($member)->count();
        // Nobody approves their own request, so what waits for them is everyone else's.
        $approves = WorkspaceAccess::of($member, $workspace)->allows(Permission::PostsApprove);

        return [
            'owned_items' => (clone $items)->count(),
            'assigned_briefs' => (clone $briefs)->count(),
            'requested_posts' => $requested,
            'approvals' => $approves ? (clone $pending)->count() - $requested : 0,
            'api_keys' => MemberApiKeys::count($member->id, $workspace->id),
            // Removing someone from their last workspace of the company deletes their account (RemoveMember).
            'other_workspaces' => $member->workspaces()
                ->where('workspaces.account_id', $workspace->account_id)
                ->whereKeyNot($workspace->id)
                ->count(),
            'items' => $items->orderBy('scheduled_on')->orderBy('id')->limit(self::LISTED)->get(['id', 'title', 'scheduled_on'])
                ->map(fn (PlanItem $item): array => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'scheduled_on' => $item->scheduled_on->toDateString(),
                    'url' => route('socialhq.plan.items.show', $item->id),
                ])->values()->all(),
            'briefs' => $briefs->with('item:id,title')->orderBy('id')->limit(self::LISTED)->get()
                ->map(fn (Brief $brief): array => [
                    'id' => $brief->id,
                    'title' => (string) $brief->item?->title,
                    'url' => route('socialhq.plan.items.show', $brief->item_id),
                ])->values()->all(),
            'plan_url' => route('socialhq.plan.show'),
            'board_url' => route('socialhq.plan.production'),
        ];
    }

    /**
     * @return Builder<PlanItem>
     */
    private static function ownedItems(Workspace $workspace, User $member): Builder
    {
        return PlanItem::query()
            ->where('workspace_id', $workspace->id)
            ->where('owner_id', $member->id)
            ->where('status', '!=', ItemStatus::Dropped)
            ->where('scheduled_on', '>=', now()->startOfMonth()->toDateString())
            ->whereDoesntHave('posts');
    }

    /**
     * @return Builder<Brief>
     */
    private static function assignedBriefs(Workspace $workspace, User $member): Builder
    {
        return Brief::query()
            ->where('workspace_id', $workspace->id)
            ->where('assignee_id', $member->id)
            ->where('stage', '!=', BriefStage::Approved);
    }
}
