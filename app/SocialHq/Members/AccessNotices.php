<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Role;
use App\SocialHq\Notices\NoticeKind;
use App\SocialHq\Notices\Notices;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Tells people in the bell when their access to a workspace changes (roles
 * audit 2026-12-01, R-13): "Your role in Himal Brew Café is now Viewer",
 * added, removed. The notice lands in the workspace they're in now, since the
 * bell lists the current workspace's notices, and names the one it is about.
 * Never throws: a notice that can't be written must not undo the change.
 */
final class AccessNotices
{
    public static function roleChanged(Workspace $workspace, string $userId, Role $role): void
    {
        self::send($userId, NoticeKind::RoleChanged, $workspace, $role);
    }

    public static function added(Workspace $workspace, string $userId, Role $role): void
    {
        self::send($userId, NoticeKind::WorkspaceAdded, $workspace, $role);
    }

    /**
     * After the removal: someone whose last membership in the company went
     * is deleted with it, and hears nothing.
     */
    public static function removed(Workspace $workspace, string $userId): void
    {
        self::send($userId, NoticeKind::WorkspaceRemoved, $workspace, null);
    }

    /**
     * People moved to another role because theirs was deleted.
     *
     * @param  Collection<int, object{user_id: string, workspace_id: string}>  $memberships
     */
    public static function rolesMoved(Collection $memberships, Role $to): void
    {
        $workspaces = Workspace::query()->whereKey($memberships->pluck('workspace_id')->unique()->all())->get()->keyBy('id');

        foreach ($memberships as $membership) {
            $workspace = $workspaces->get($membership->workspace_id);

            if ($workspace !== null) {
                self::roleChanged($workspace, (string) $membership->user_id, $to);
            }
        }
    }

    private static function send(string $userId, NoticeKind $kind, Workspace $workspace, ?Role $role): void
    {
        rescue(function () use ($userId, $kind, $workspace, $role): void {
            $user = User::query()->find($userId);

            if ($user === null) {
                return;
            }

            // The bell they see now; a removed person's current workspace has already moved on.
            $listedIn = $user->current_workspace_id ?? ($kind === NoticeKind::WorkspaceRemoved ? null : $workspace->id);

            if ($listedIn === null || ($kind === NoticeKind::WorkspaceRemoved && $listedIn === $workspace->id)) {
                return;
            }

            $actor = Auth::user();

            Notices::accessChanged($user, $kind, $listedIn, array_filter([
                'workspace' => $workspace->name,
                'role' => $role?->name,
                'actor' => $actor instanceof User && $actor->id !== $user->id ? $actor->name : null,
            ], fn (?string $value): bool => $value !== null));
        });
    }
}
