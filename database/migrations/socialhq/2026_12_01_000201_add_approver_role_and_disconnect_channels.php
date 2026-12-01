<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Roles audit 2026-12-01 (R-8, R-9).
 *
 * - Every company that has its built-in roles gets the sixth one, Approver
 *   (approve posts, approve plan work, comment), between Designer and Viewer.
 *   A custom role already called "Approver" keeps its people and switches and
 *   is renamed "Approver (custom)", since built-in names are reserved.
 * - "Disconnect channels" is split out of "Manage channels": Admin holds it,
 *   and so does every custom role that manages channels today, so nobody
 *   loses what they could do. The built-in Manager (and the other built-in
 *   roles) don't get it: a disconnect deletes the channel's posts and Insights.
 * - "Approve posts" no longer needs "Publish without approval"; no stored role
 *   changes for that.
 *
 * Plain rows only, never the app's code (.ai/rules/migrations.md): the
 * catalog order and the Approver's switches are written out here.
 */
return new class extends Migration
{
    private const ORDER = [
        'posts.create', 'posts.publish', 'posts.approve', 'repurpose.manage',
        'plan.manage', 'plan.copy', 'plan.creative', 'plan.approve',
        'comment',
        'brand.edit', 'ai.use',
        'channels.manage', 'channels.disconnect', 'team.manage', 'workspace.settings',
        'api_keys.manage', 'webhooks.manage',
    ];

    private const APPROVER = ['name' => 'Approver', 'position' => 5, 'permissions' => ['posts.approve', 'plan.approve', 'comment']];

    private const VIEWER_POSITION = ['before' => 5, 'after' => 6];

    private const CUSTOM_SUFFIX = ' (custom)';

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->addApprover();

            DB::table('shq_roles')->where('key', 'viewer')->update(['position' => self::VIEWER_POSITION['after']]);

            DB::table('shq_roles')->orderBy('id')->lockForUpdate()->get(['id', 'key', 'permissions'])->each(function (object $role): void {
                $current = $this->decode($role->permissions);
                $gainsDisconnect = $role->key === 'admin' || ($role->key === null && in_array('channels.manage', $current, true));

                if (! $gainsDisconnect || in_array('channels.disconnect', $current, true)) {
                    return;
                }

                DB::table('shq_roles')->where('id', $role->id)->update(['permissions' => json_encode($this->ordered([...$current, 'channels.disconnect']))]);
            });
        });
    }

    /**
     * A role is never deleted while people have it: an Approver in use becomes
     * a custom role with the same switches, so its people keep their access.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('shq_roles')->orderBy('id')->lockForUpdate()->get(['id', 'permissions'])->each(function (object $role): void {
                $current = $this->decode($role->permissions);

                if (in_array('channels.disconnect', $current, true)) {
                    DB::table('shq_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_diff($current, ['channels.disconnect'])))]);
                }
            });

            DB::table('shq_roles')->where('key', 'approver')->orderBy('id')->get(['id'])->each(function (object $role): void {
                $inUse = DB::table('user_workspace')->where('shq_role_id', $role->id)->exists()
                    || DB::table('invites')->where('shq_role_id', $role->id)->exists();

                if ($inUse) {
                    DB::table('shq_roles')->where('id', $role->id)->update(['key' => null, 'position' => 100]);
                } else {
                    DB::table('shq_roles')->where('id', $role->id)->delete();
                }
            });

            DB::table('shq_roles')->where('key', 'viewer')->update(['position' => self::VIEWER_POSITION['before']]);
        });
    }

    private function addApprover(): void
    {
        $now = now();
        $accounts = DB::table('shq_roles')->whereNotNull('key')->distinct()->orderBy('account_id')->pluck('account_id');

        foreach ($accounts as $accountId) {
            if (DB::table('shq_roles')->where('account_id', $accountId)->where('key', 'approver')->exists()) {
                continue;
            }

            $this->renameCustomApprover($accountId);

            DB::table('shq_roles')->insert([
                'id' => (string) Str::uuid7(),
                'account_id' => $accountId,
                'key' => 'approver',
                'name' => self::APPROVER['name'],
                'normalized_name' => Str::lower(self::APPROVER['name']),
                'description' => null,
                'permissions' => json_encode(self::APPROVER['permissions']),
                'position' => self::APPROVER['position'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * A custom role named like the new built-in one gets a free name.
     */
    private function renameCustomApprover(string $accountId): void
    {
        $custom = DB::table('shq_roles')->where('account_id', $accountId)->where('normalized_name', Str::lower(self::APPROVER['name']))->first(['id']);

        if ($custom === null) {
            return;
        }

        $number = 1;

        do {
            $name = self::APPROVER['name'].self::CUSTOM_SUFFIX.($number > 1 ? " {$number}" : '');
            $number++;
        } while (DB::table('shq_roles')->where('account_id', $accountId)->where('normalized_name', Str::lower($name))->exists());

        DB::table('shq_roles')->where('id', $custom->id)->update(['name' => $name, 'normalized_name' => Str::lower($name)]);
    }

    /**
     * @return list<string>
     */
    private function decode(mixed $permissions): array
    {
        $decoded = is_string($permissions) ? json_decode($permissions, true) : $permissions;

        return array_values(array_filter(is_array($decoded) ? $decoded : [], is_string(...)));
    }

    /**
     * Known keys in catalog order.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function ordered(array $permissions): array
    {
        return array_values(array_filter(self::ORDER, fn (string $key): bool => in_array($key, $permissions, true)));
    }
};
