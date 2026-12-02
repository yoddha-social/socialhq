<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

/**
 * The permissions a role can hold in a workspace. Each one is a single check
 * in the app (WorkspacePolicy, PlanAccess, BrandKnowledge, AiAccess), so a
 * switch never promises more than the app enforces. Seeing the workspace
 * (calendar, posts, insights, brand knowledge, the plan) comes with
 * membership and is not a permission.
 *
 * Owner-only things (roles, company AI, creating and deleting workspaces,
 * billing) are not permissions: no role can hold them.
 */
final class Permission
{
    public const PostsCreate = 'posts.create';

    public const PostsPublish = 'posts.publish';

    public const PostsApprove = 'posts.approve';

    public const RepurposeManage = 'repurpose.manage';

    public const PlanManage = 'plan.manage';

    public const PlanCopy = 'plan.copy';

    public const PlanCreative = 'plan.creative';

    public const PlanApprove = 'plan.approve';

    public const Comment = 'comment';

    public const BrandEdit = 'brand.edit';

    public const AiUse = 'ai.use';

    public const ChannelsManage = 'channels.manage';

    public const ChannelsDisconnect = 'channels.disconnect';

    public const TeamManage = 'team.manage';

    public const WorkspaceSettings = 'workspace.settings';

    public const ApiKeysManage = 'api_keys.manage';

    public const WebhooksManage = 'webhooks.manage';

    /**
     * The catalog in display order, by group. A permission's `needs` must be
     * held with it: publishing needs writing, and disconnecting a channel
     * needs managing channels. Approving posts stands on its own (roles audit
     * 2026-12-01, R-8): an approver schedules a request as it was asked, and
     * changing its text still needs "Write posts".
     *
     * @var array<string, array<string, list<string>>>
     */
    private const GROUPS = [
        'posts' => [
            self::PostsCreate => [],
            self::PostsPublish => [self::PostsCreate],
            self::PostsApprove => [],
            self::RepurposeManage => [self::PostsPublish],
        ],
        // Copy and creatives cover the person's own or assigned items; with
        // "Manage the plan", every item (PlanAccess).
        'plan' => [
            self::PlanManage => [],
            self::PlanCopy => [],
            self::PlanCreative => [],
            self::PlanApprove => [],
        ],
        'comments' => [
            self::Comment => [],
        ],
        'content' => [
            self::BrandEdit => [],
            self::AiUse => [],
        ],
        'workspace' => [
            self::ChannelsManage => [],
            // Disconnecting deletes the channel's posts and Insights history (R-9).
            self::ChannelsDisconnect => [self::ChannelsManage],
            self::TeamManage => [],
            self::WorkspaceSettings => [],
        ],
        'integrations' => [
            self::ApiKeysManage => [],
            self::WebhooksManage => [],
        ],
    ];

    /**
     * Every permission key, in display order.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array_merge(...array_map(array_keys(...), array_values(self::GROUPS)));
    }

    /**
     * @return array<string, list<string>> group key => its permission keys
     */
    public static function groups(): array
    {
        return array_map(array_keys(...), self::GROUPS);
    }

    public static function exists(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    /**
     * The permissions this one needs directly.
     *
     * @return list<string>
     */
    public static function needs(string $permission): array
    {
        foreach (self::GROUPS as $permissions) {
            if (array_key_exists($permission, $permissions)) {
                return $permissions[$permission];
            }
        }

        return [];
    }

    /**
     * Pairs (permission, what it needs) that this set breaks.
     *
     * @param  list<string>  $permissions
     * @return list<array{permission: string, needs: string}>
     */
    public static function unmetNeeds(array $permissions): array
    {
        $unmet = [];

        foreach ($permissions as $permission) {
            foreach (self::needs($permission) as $need) {
                if (! in_array($need, $permissions, true)) {
                    $unmet[] = ['permission' => $permission, 'needs' => $need];
                }
            }
        }

        return $unmet;
    }

    /**
     * Known keys only, without duplicates, in catalog order. Stored sets go
     * through this when read, so a key dropped from the catalog grants nothing.
     *
     * @param  iterable<mixed>  $permissions
     * @return list<string>
     */
    public static function normalize(iterable $permissions): array
    {
        $given = [];

        foreach ($permissions as $permission) {
            if (is_string($permission)) {
                $given[$permission] = true;
            }
        }

        return array_values(array_filter(self::all(), fn (string $permission): bool => isset($given[$permission])));
    }

    /**
     * The catalog for pages: each group with its permissions and what they need.
     *
     * @return list<array{key: string, permissions: list<array{key: string, needs: list<string>}>}>
     */
    public static function catalog(): array
    {
        $catalog = [];

        foreach (self::GROUPS as $group => $permissions) {
            $catalog[] = [
                'key' => $group,
                'permissions' => array_map(
                    fn (string $key, array $needs): array => ['key' => $key, 'needs' => $needs],
                    array_keys($permissions),
                    array_values($permissions),
                ),
            ];
        }

        return $catalog;
    }
}
