<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessEvent;
use App\SocialHq\Access\AccessEventAction;
use App\SocialHq\Access\AccessLog;

/**
 * "Who got which role in the upgrade" (roles audit 2026-12-01, R-25): when
 * roles arrived, every member who wasn't an admin became Editor (members who
 * published directly became Manager where "members always reviewed" was off).
 * The migration recorded each role it gave (`upgrade_role_given`); the account
 * owner sees the list once on Settings › Members, with a link to review the
 * roles, until they close it (`upgrade_roles_reviewed`).
 */
final class UpgradeRoles
{
    /** The list shows this many people; the rest are counted. */
    public const int LISTED = 50;

    /**
     * @return array{total: int, entries: list<array{name: string, email: string|null, invite: bool, role: string|null, workspace: string|null}>}|null
     */
    public static function review(User $viewer, Workspace $workspace): ?array
    {
        if (! $viewer->ownsAccountOf($workspace)) {
            return null;
        }

        $events = AccessEvent::query()->where('account_id', $workspace->account_id);

        if ((clone $events)->where('action', AccessEventAction::UpgradeRolesReviewed)->exists()) {
            return null;
        }

        $given = (clone $events)->where('action', AccessEventAction::UpgradeRoleGiven);
        $total = (clone $given)->count();

        if ($total === 0) {
            return null;
        }

        $entries = $given->orderBy('id')->limit(self::LISTED)->get();
        $workspaces = Workspace::query()->whereKey($entries->pluck('workspace_id')->filter()->unique()->all())->pluck('name', 'id');

        return [
            'total' => $total,
            'entries' => $entries->map(fn (AccessEvent $entry): array => [
                'name' => (string) (data_get($entry->data, 'member.name') ?? data_get($entry->data, 'email')),
                'email' => data_get($entry->data, 'member.email') ?? data_get($entry->data, 'email'),
                'invite' => $entry->member_id === null,
                'role' => data_get($entry->data, 'role'),
                'workspace' => $workspaces->get($entry->workspace_id),
            ])->values()->all(),
        ];
    }

    public static function dismiss(User $viewer, Workspace $workspace): void
    {
        abort_unless($viewer->ownsAccountOf($workspace), 403);

        if (self::review($viewer, $workspace) !== null) {
            AccessLog::upgradeRolesReviewed($workspace->account_id);
        }
    }
}
