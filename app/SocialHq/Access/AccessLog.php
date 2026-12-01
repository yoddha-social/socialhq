<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

use App\Models\Invite;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * The record of access changes (`shq_access_events`). The actor is whoever
 * is signed in for the request (null for the system: a migration, a job),
 * kept by id and by name, so the entry still says who after they're deleted.
 * Each entry keeps names and permissions as they were, so it still reads
 * after the role or the person is gone.
 *
 * API keys a change stops or brings back are counted in its entry
 * (`api_keys`: `paused` or `resumed`): a key works only while its person's
 * role has "Manage API keys" (WorkspacePolicy::useApiKeys), so a role change
 * never cancels one for good.
 */
final class AccessLog
{
    /**
     * @param  list<string>|null  $before  what the role granted before the change
     * @param  array{paused?: int, resumed?: int}  $apiKeys
     */
    public static function roleSaved(Role $role, AccessEventAction $action, ?array $before = null, ?string $nameBefore = null, array $apiKeys = []): void
    {
        self::record($role->account_id, $action, roleId: $role->id, data: array_filter([
            'role' => $role->name,
            'name_before' => $nameBefore !== null && $nameBefore !== $role->name ? $nameBefore : null,
            'permissions_before' => $before,
            'permissions' => $role->grantedPermissions(),
            'api_keys' => self::keys($apiKeys),
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @param  array{paused?: int, resumed?: int}  $apiKeys
     */
    public static function roleDeleted(Role $role, ?Role $movedTo, int $moved, array $apiKeys = []): void
    {
        self::record($role->account_id, AccessEventAction::RoleDeleted, roleId: $role->id, data: array_filter([
            'role' => $role->name,
            'permissions' => $role->grantedPermissions(),
            'moved' => $moved,
            'moved_to' => RoleResource::summary($movedTo),
            'api_keys' => self::keys($apiKeys),
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @param  array{paused?: int, resumed?: int}  $apiKeys
     */
    public static function memberRoleChanged(Workspace $workspace, string $memberId, ?Role $from, Role $to, array $apiKeys = []): void
    {
        self::record($workspace->account_id, AccessEventAction::MemberRoleChanged, $workspace, $to->id, $memberId, array_filter([
            'member' => self::person($memberId),
            'from' => RoleResource::summary($from),
            'to' => RoleResource::summary($to),
            'api_keys' => self::keys($apiKeys),
        ], fn (mixed $value): bool => $value !== null));
    }

    public static function inviteSent(Workspace $workspace, string $email, Role $role): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteSent, $workspace, $role->id, data: [
            'email' => $email,
            'role' => $role->name,
        ]);
    }

    public static function inviteRoleChanged(Workspace $workspace, string $email, ?Role $from, Role $to): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteRoleChanged, $workspace, $to->id, data: [
            'email' => $email,
            'from' => RoleResource::summary($from),
            'to' => RoleResource::summary($to),
        ]);
    }

    /**
     * Someone joined a workspace through their invite (the actor is them).
     */
    public static function inviteAccepted(Workspace $workspace, User $member, Role $role, string $email): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteAccepted, $workspace, $role->id, $member->id, [
            'member' => ['name' => $member->name, 'email' => $member->email],
            'email' => $email,
            'role' => $role->name,
        ]);
    }

    public static function inviteCancelled(Workspace $workspace, Invite $invite, ?Role $role): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteCancelled, $workspace, $role?->id, data: [
            'email' => $invite->email,
            'role' => $role?->name,
        ]);
    }

    public static function inviteResent(Workspace $workspace, Invite $invite, ?Role $role, bool $wasExpired): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteResent, $workspace, $role?->id, data: [
            'email' => $invite->email,
            'role' => $role?->name,
            'was_expired' => $wasExpired,
            'expires_at' => $invite->expires_at?->toIso8601ZuluString(),
        ]);
    }

    /**
     * An invite's link stopped working (written by `socialhq:invites:expired`, no actor).
     */
    public static function inviteExpired(Workspace $workspace, Invite $invite, ?Role $role): void
    {
        self::record($workspace->account_id, AccessEventAction::InviteExpired, $workspace, $role?->id, data: [
            'email' => $invite->email,
            'role' => $role?->name,
            'expired_at' => $invite->expires_at?->toIso8601ZuluString(),
        ]);
    }

    /**
     * A teammate added to a workspace from Settings › Members, without an invite.
     */
    public static function memberAdded(Workspace $workspace, User $member, Role $role): void
    {
        self::record($workspace->account_id, AccessEventAction::MemberAdded, $workspace, $role->id, $member->id, [
            'member' => ['name' => $member->name, 'email' => $member->email],
            'role' => $role->name,
        ]);
    }

    public static function accessGranted(Workspace $workspace, User $member, Role $role): void
    {
        self::record($workspace->account_id, AccessEventAction::AccessGranted, $workspace, $role->id, $member->id, [
            'member' => ['name' => $member->name, 'email' => $member->email],
            'role' => $role->name,
        ]);
    }

    /**
     * The owner read and closed "Who got which role in the upgrade".
     */
    public static function upgradeRolesReviewed(string $accountId): void
    {
        self::record($accountId, AccessEventAction::UpgradeRolesReviewed);
    }

    /**
     * Removing a member can delete their user, so the entry is read before
     * the removal and written by the returned callback once it succeeded.
     *
     * @return Closure(): void
     */
    public static function removalOf(Workspace $workspace, string $memberId): Closure
    {
        $role = Role::query()->find($workspace->members()->whereKey($memberId)->value('user_workspace.shq_role_id'));
        $data = ['member' => self::person($memberId), 'role' => $role?->name];

        return fn () => self::record($workspace->account_id, AccessEventAction::MemberRemoved, $workspace, $role?->id, $memberId, $data);
    }

    /**
     * @return array{name: string|null, email: string|null}
     */
    private static function person(string $userId): array
    {
        $user = User::query()->find($userId, ['name', 'email']);

        return ['name' => $user?->name, 'email' => $user?->email];
    }

    /**
     * @param  array{paused?: int, resumed?: int}  $apiKeys
     * @return array{paused?: int, resumed?: int}|null
     */
    private static function keys(array $apiKeys): ?array
    {
        $counted = array_filter($apiKeys, fn (int $count): bool => $count > 0);

        return $counted === [] ? null : $counted;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function record(
        string $accountId,
        AccessEventAction $action,
        ?Workspace $workspace = null,
        ?string $roleId = null,
        ?string $memberId = null,
        array $data = [],
    ): void {
        $actor = Auth::user();

        AccessEvent::query()->create([
            'account_id' => $accountId,
            'workspace_id' => $workspace?->id,
            'actor_id' => $actor?->getAuthIdentifier(),
            'actor_name' => $actor instanceof User ? $actor->name : null,
            'action' => $action,
            'role_id' => $roleId,
            'member_id' => $memberId,
            'data' => $data,
        ]);
    }
}
