<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Roles audit 2026-12-01 (R-25, OP-4): the access history starts complete.
 * Every membership and pending invite that holds a role when roles arrive
 * gets a "role given by the upgrade" entry (`upgrade_role_given`, no actor),
 * with the person's name and email and the role's name as they are now. The
 * account owner holds everything whatever their membership says, so their
 * own memberships are left out. The owner sees the list once on Settings ›
 * Members ("Who got which role in the upgrade") until they dismiss it.
 *
 * A company that already has upgrade entries is skipped, so running it again
 * adds nothing. Plain rows only (.ai/rules/migrations.md).
 */
return new class extends Migration
{
    private const ACTION = 'upgrade_role_given';

    public function up(): void
    {
        $recorded = DB::table('shq_access_events')->where('action', self::ACTION)->distinct()->pluck('account_id')->flip();
        $roles = DB::table('shq_roles')->get(['id', 'name', 'key'])->keyBy('id');
        $now = now();

        DB::table('user_workspace')
            ->join('workspaces', 'workspaces.id', '=', 'user_workspace.workspace_id')
            ->join('accounts', 'accounts.id', '=', 'workspaces.account_id')
            ->join('users', 'users.id', '=', 'user_workspace.user_id')
            ->whereNotNull('user_workspace.shq_role_id')
            ->where(fn ($query) => $query->whereNull('accounts.owner_id')->orWhereColumn('users.id', '!=', 'accounts.owner_id'))
            ->orderBy('user_workspace.user_id')
            ->orderBy('user_workspace.workspace_id')
            ->select([
                'user_workspace.user_id', 'user_workspace.workspace_id', 'user_workspace.shq_role_id',
                'workspaces.account_id', 'users.name', 'users.email',
            ])
            ->chunk(500, function ($memberships) use ($recorded, $roles, $now): void {
                $rows = [];

                foreach ($memberships as $membership) {
                    if ($recorded->has($membership->account_id)) {
                        continue;
                    }

                    $rows[] = $this->row($membership->account_id, $membership->workspace_id, $membership->shq_role_id, $membership->user_id, [
                        'member' => ['name' => $membership->name, 'email' => $membership->email],
                        'role' => $roles->get($membership->shq_role_id)?->name,
                        'role_key' => $roles->get($membership->shq_role_id)?->key,
                    ], $now);
                }

                DB::table('shq_access_events')->insert($rows);
            });

        DB::table('invites')
            ->whereNull('accepted_at')
            ->whereNotNull('shq_role_id')
            ->orderBy('id')
            ->select(['id', 'account_id', 'email', 'shq_role_id', 'workspaces'])
            ->chunk(500, function ($invites) use ($recorded, $roles, $now): void {
                $rows = [];

                foreach ($invites as $invite) {
                    if ($recorded->has($invite->account_id)) {
                        continue;
                    }

                    $workspaces = json_decode((string) $invite->workspaces, true);

                    foreach (is_array($workspaces) ? $workspaces : [] as $workspaceId) {
                        if (! DB::table('workspaces')->where('id', $workspaceId)->where('account_id', $invite->account_id)->exists()) {
                            continue;
                        }

                        $rows[] = $this->row($invite->account_id, (string) $workspaceId, $invite->shq_role_id, null, [
                            'email' => $invite->email,
                            'role' => $roles->get($invite->shq_role_id)?->name,
                            'role_key' => $roles->get($invite->shq_role_id)?->key,
                        ], $now);
                    }
                }

                DB::table('shq_access_events')->insert($rows);
            });
    }

    public function down(): void
    {
        DB::table('shq_access_events')->whereIn('action', [self::ACTION, 'upgrade_roles_reviewed'])->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function row(string $accountId, string $workspaceId, string $roleId, ?string $memberId, array $data, mixed $now): array
    {
        return [
            'account_id' => $accountId,
            'workspace_id' => $workspaceId,
            'actor_id' => null,
            'actor_name' => null,
            'action' => self::ACTION,
            'role_id' => $roleId,
            'member_id' => $memberId,
            'data' => json_encode($data),
            'created_at' => $now,
        ];
    }
};
