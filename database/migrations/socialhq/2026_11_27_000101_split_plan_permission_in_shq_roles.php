<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Roles review 2026-11-26 (S1, B2): "Work on plans" (plan.edit) becomes
 * "Manage the plan", "Write copy" and "Work on creatives", and "Comment" is
 * new. A built-in role still on its old switches gets the new defaults
 * (Manager also gains "Manage channels"); any other role keeps what it could
 * do: plan.edit becomes all three planning switches, and every role gets
 * "Comment", which every member had before. The permission lists are written
 * out here on purpose, so the migration doesn't change when the catalog does.
 */
return new class extends Migration
{
    private const ORDER = [
        'posts.create', 'posts.publish', 'posts.approve', 'repurpose.manage',
        'plan.manage', 'plan.copy', 'plan.creative', 'plan.approve',
        'comment',
        'brand.edit', 'ai.use',
        'channels.manage', 'team.manage', 'workspace.settings',
        'api_keys.manage', 'webhooks.manage',
    ];

    private const OLD_DEFAULTS = [
        'manager' => ['posts.create', 'posts.publish', 'posts.approve', 'repurpose.manage', 'plan.edit', 'plan.approve', 'brand.edit', 'ai.use'],
        'editor' => ['posts.create', 'plan.edit', 'ai.use'],
        'designer' => ['plan.edit', 'ai.use'],
        'viewer' => [],
    ];

    private const NEW_DEFAULTS = [
        'manager' => ['posts.create', 'posts.publish', 'posts.approve', 'repurpose.manage', 'plan.manage', 'plan.copy', 'plan.creative', 'plan.approve', 'comment', 'brand.edit', 'ai.use', 'channels.manage'],
        'editor' => ['posts.create', 'plan.copy', 'comment', 'ai.use'],
        'designer' => ['plan.creative', 'comment', 'ai.use'],
        'viewer' => ['comment'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('shq_roles')->orderBy('id')->lockForUpdate()->get(['id', 'key', 'permissions'])->each(function (object $role): void {
                $current = $this->decode($role->permissions);

                if ($role->key === 'admin') {
                    $next = self::ORDER;
                } elseif ($role->key !== null && isset(self::OLD_DEFAULTS[$role->key]) && $this->same($current, self::OLD_DEFAULTS[$role->key])) {
                    $next = self::NEW_DEFAULTS[$role->key];
                } else {
                    $next = $current;

                    if (in_array('plan.edit', $current, true)) {
                        $next = [...$next, 'plan.manage', 'plan.copy', 'plan.creative'];
                    }

                    $next[] = 'comment';
                }

                DB::table('shq_roles')->where('id', $role->id)->update(['permissions' => json_encode($this->ordered($next))]);
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('shq_roles')->orderBy('id')->lockForUpdate()->get(['id', 'permissions'])->each(function (object $role): void {
                $current = $this->decode($role->permissions);
                $planning = array_intersect($current, ['plan.manage', 'plan.copy', 'plan.creative']);
                $next = array_values(array_diff($current, ['plan.manage', 'plan.copy', 'plan.creative', 'comment']));

                if ($planning !== []) {
                    $next[] = 'plan.edit';
                }

                DB::table('shq_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique($next)))]);
            });
        });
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
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private function same(array $a, array $b): bool
    {
        $a = array_values(array_unique($a));
        $b = array_values(array_unique($b));
        sort($a);
        sort($b);

        return $a === $b;
    }

    /**
     * Known keys in catalog order; plan.edit is gone.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function ordered(array $permissions): array
    {
        return array_values(array_filter(self::ORDER, fn (string $key): bool => in_array($key, $permissions, true)));
    }
};
