<?php

declare(strict_types=1);

namespace App\SocialHq\Members;

use App\Models\AccessToken;
use App\SocialHq\Access\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * How many of someone's REST API keys a role change touches (roles audit
 * 2026-12-01, R-19). A key works only while its person's role has "Manage
 * API keys" (WorkspacePolicy::useApiKeys, asked on every API request), so a
 * role change pauses keys instead of cancelling them, and they work again if
 * the permission comes back. Only live keys count: not revoked, not expired.
 * The account owner holds every permission whatever their role, so their
 * keys never pause.
 */
final class MemberApiKeys
{
    public static function count(string $userId, string $workspaceId): int
    {
        return AccessToken::query()
            ->where('oauth_access_tokens.user_id', $userId)
            ->where('oauth_access_tokens.workspace_id', $workspaceId)
            ->liveApiKey()
            ->count();
    }

    /**
     * Live keys of everyone who holds the role in any workspace of its company.
     */
    public static function countForRole(Role $role): int
    {
        $ownerId = DB::table('accounts')->where('id', $role->account_id)->value('owner_id');

        return AccessToken::query()
            ->join('user_workspace', fn (JoinClause $join) => $join
                ->on('user_workspace.user_id', '=', 'oauth_access_tokens.user_id')
                ->on('user_workspace.workspace_id', '=', 'oauth_access_tokens.workspace_id'))
            ->where('user_workspace.shq_role_id', $role->id)
            ->when($ownerId !== null, fn (Builder $query): Builder => $query->where('oauth_access_tokens.user_id', '!=', $ownerId))
            ->liveApiKey()
            ->count();
    }

    /**
     * What a move from one set of permissions to another does to these keys.
     *
     * @return array{paused?: int, resumed?: int}
     */
    public static function change(bool $before, bool $after, int $keys): array
    {
        return match (true) {
            $before && ! $after => ['paused' => $keys],
            ! $before && $after => ['resumed' => $keys],
            default => [],
        };
    }
}
