<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

use App\Models\Account;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one person may do in one workspace, from one read of their membership
 * and its role:
 *
 * - the account owner holds every permission;
 * - a member holds their role's permissions;
 * - a membership without a role (rows written before roles, or by code that
 *   only sets the flags) holds what the upgrade would have given it: Admin's
 *   permissions for an admin, the company's Editor role for anyone else
 *   (roles audit 2026-12-01, BE-8 and R-29: never the old flags' wider set,
 *   and SOCIALHQ_MEMBERS_ALWAYS_REVIEWED no longer decides);
 * - anyone else, a role of another company, or a role id whose role is
 *   gone, holds nothing (fail closed, never the flags).
 *
 * Seeing the workspace comes with membership ($isMember). Agents (API keys,
 * MCP) are capped on top of this by ApprovalRules and AdminSettings. The
 * answer is remembered for the rest of the request or job (AccessMemo).
 */
final readonly class WorkspaceAccess
{
    /**
     * @param  list<string>  $permissions
     */
    private function __construct(
        public bool $isOwner,
        public bool $isMember,
        public ?Role $role,
        public array $permissions,
    ) {}

    public static function of(User $user, Workspace $workspace): self
    {
        return AccessMemo::remember(
            "access:{$user->id}:{$user->account_id}:{$workspace->id}:{$workspace->account_id}",
            fn (): self => self::read($user, $workspace),
        );
    }

    /**
     * Drops what the current request or job remembered (AccessMemo), after a
     * change to someone's role or membership in it.
     */
    public static function forget(): void
    {
        AccessMemo::forget();
    }

    private static function read(User $user, Workspace $workspace): self
    {
        if ($workspace->account_id !== $user->account_id) {
            return self::none();
        }

        if (self::ownsAccount($user, $workspace)) {
            return self::owner();
        }

        $membership = DB::table('user_workspace')
            ->leftJoin('shq_roles', 'shq_roles.id', '=', 'user_workspace.shq_role_id')
            ->where('user_workspace.user_id', $user->id)
            ->where('user_workspace.workspace_id', $workspace->id)
            ->first([
                'user_workspace.is_admin',
                'user_workspace.shq_role_id',
                'shq_roles.id as role_id',
                'shq_roles.account_id as role_account_id',
                'shq_roles.key as role_key',
                'shq_roles.name as role_name',
                'shq_roles.description as role_description',
                'shq_roles.permissions as role_permissions',
                'shq_roles.position as role_position',
            ]);

        if ($membership === null) {
            return self::none();
        }

        // A role id whose role isn't there grants nothing (fail closed), never the flags.
        if ($membership->shq_role_id !== null && $membership->role_id === null) {
            return new self(false, true, null, []);
        }

        $role = $membership->role_id === null ? null : (new Role)->newFromBuilder([
            'id' => $membership->role_id,
            'account_id' => $membership->role_account_id,
            'key' => $membership->role_key,
            'name' => $membership->role_name,
            'description' => $membership->role_description,
            'permissions' => $membership->role_permissions,
            'position' => $membership->role_position,
        ]);

        return self::forMembership($workspace, (bool) $membership->is_admin, $role);
    }

    /**
     * For a membership pivot already loaded (Workspace::members() carries
     * shq_role_id). Pass the company's roles keyed by id when checking many
     * members, so each one costs no query.
     *
     * @param  Collection<string, Role>|null  $roles
     */
    public static function through(User $user, Workspace $workspace, ?object $pivot, ?Collection $roles = null): self
    {
        if ($workspace->account_id !== $user->account_id) {
            return self::none();
        }

        if (self::ownsAccount($user, $workspace)) {
            return self::owner();
        }

        if ($pivot === null) {
            return self::none();
        }

        $roleId = $pivot->shq_role_id ?? null;
        $role = $roleId === null ? null : ($roles !== null ? $roles->get($roleId) : Role::query()->find($roleId));

        // A role id whose role isn't there (or is another company's) grants nothing, as in of().
        if ($roleId !== null && $role === null) {
            return new self(false, true, null, []);
        }

        return self::forMembership($workspace, (bool) ($pivot->is_admin ?? false), $role, $roles);
    }

    /**
     * @param  Collection<string, Role>|null  $roles
     */
    private static function forMembership(Workspace $workspace, bool $isAdmin, ?Role $role, ?Collection $roles = null): self
    {
        if ($role === null) {
            return new self(false, true, null, self::roleLessPermissions($workspace, $isAdmin, $roles));
        }

        // A role of another company grants nothing (fail closed), but the person stays a member.
        if ($role->account_id !== $workspace->account_id) {
            return new self(false, true, $role, []);
        }

        return new self(false, true, $role, $role->grantedPermissions());
    }

    /**
     * What a membership without a role holds: what the upgrade gives the same
     * flags, Admin for an admin and the company's Editor role (its defaults
     * until the company has its roles) for anyone else.
     *
     * @param  Collection<string, Role>|null  $roles
     * @return list<string>
     */
    private static function roleLessPermissions(Workspace $workspace, bool $isAdmin, ?Collection $roles): array
    {
        if ($isAdmin) {
            return Permission::all();
        }

        $editor = $roles?->first(fn (Role $role): bool => $role->key === BuiltInRole::Editor && $role->account_id === $workspace->account_id)
            ?? Role::query()->forAccount($workspace->account_id)->where('key', BuiltInRole::Editor->value)->first();

        return $editor?->grantedPermissions() ?? BuiltInRole::Editor->defaultPermissions();
    }

    /**
     * Whether the user owns the workspace's company, read once per request or
     * job for the company (a page checking every member asked it per member).
     */
    private static function ownsAccount(User $user, Workspace $workspace): bool
    {
        if ($workspace->account_id !== $user->account_id) {
            return false;
        }

        if ($user->relationLoaded('account')) {
            return $user->account?->owner_id === $user->id;
        }

        $ownerId = AccessMemo::remember(
            "owner:{$workspace->account_id}",
            fn (): ?string => $workspace->relationLoaded('account')
                ? $workspace->account?->owner_id
                : Account::query()->whereKey($workspace->account_id)->value('owner_id'),
        );

        return $ownerId === $user->id;
    }

    private static function owner(): self
    {
        return new self(true, true, null, Permission::all());
    }

    private static function none(): self
    {
        return new self(false, false, null, []);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * Whether this person holds every permission in $permissions.
     *
     * @param  list<string>  $permissions
     */
    public function holdsAll(array $permissions): bool
    {
        return array_diff($permissions, $this->permissions) === [];
    }

    /**
     * The role as pages show it: null for the owner and for a membership
     * without a role. It carries what the role does (a sentence, or null
     * when none is true any more) so people can see their own role (roles
     * audit UX-1). Its permissions are the access's own (`permissions`).
     *
     * @return array{id: string, key: string|null, name: string, description: string|null, built_in: bool, changed: bool}|null
     */
    public function roleSummary(): ?array
    {
        $role = RoleResource::described($this->role);

        return $role === null ? null : Arr::except($role, 'permissions');
    }
}
