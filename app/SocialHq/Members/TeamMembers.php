<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\AccessLog;
use App\SocialHq\Access\Role;
use App\SocialHq\Access\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Add from your team" on Settings › Members (roles audit 2026-12-01, R-7):
 * someone already in the company joins another of its workspaces with a
 * role, at once and without an invite. They get a notice in the bell.
 */
final class TeamMembers
{
    /**
     * People of the company who belong to at least one of its workspaces but
     * not this one. The account owner holds everything everywhere, so they're
     * never offered; nor is anyone still waiting for access (no workspace yet).
     *
     * @return Builder<User>
     */
    public static function candidates(Workspace $workspace): Builder
    {
        return User::query()
            ->where('account_id', $workspace->account_id)
            ->when($workspace->account?->owner_id !== null, fn (Builder $query): Builder => $query->whereKeyNot($workspace->account->owner_id))
            ->whereHas('workspaces', fn (Builder $query): Builder => $query->where('workspaces.account_id', $workspace->account_id))
            ->whereDoesntHave('workspaces', fn (Builder $query): Builder => $query->whereKey($workspace->id));
    }

    /**
     * @return list<array{id: string, name: string, email: string, photo_url: string|null}>
     */
    public static function list(Workspace $workspace): array
    {
        return self::candidates($workspace)
            ->with('avatarMedia')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'photo_url' => $user->photo_url,
            ])
            ->values()
            ->all();
    }

    /**
     * Adds the teammate with the role. The caller checked that the actor may
     * give it (MemberRoles::mayAssign). The role is read under a shared lock,
     * as Roles::assign() does, so the flag mirrors match it.
     */
    public static function add(Workspace $workspace, User $member, Role $role): void
    {
        abort_unless($role->account_id === $workspace->account_id && $member->account_id === $workspace->account_id, 404);

        try {
            DB::transaction(function () use ($workspace, $member, $role): void {
                $current = Role::query()->sharedLock()->findOrFail($role->id);

                if ($workspace->members()->whereKey($member->id)->exists()) {
                    throw ValidationException::withMessages(['user_id' => __('socialhq_members.add.already_here', ['name' => $member->name])]);
                }

                $workspace->members()->attach($member->id, Roles::membershipColumns($current));
                AccessLog::memberAdded($workspace, $member, $current);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['user_id' => __('socialhq_members.add.already_here', ['name' => $member->name])]);
        }

        AccessNotices::added($workspace, $member->id, $role);
    }
}
