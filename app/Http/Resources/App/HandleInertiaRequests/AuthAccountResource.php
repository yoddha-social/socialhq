<?php

declare(strict_types=1);

namespace App\Http\Resources\App\HandleInertiaRequests;

use App\Models\Account;

class AuthAccountResource
{
    /**
     * Social HQ: `owner` names the account owner, the person who changes
     * roles, so a member reads who to ask (roles audit UX-1, UX-23).
     *
     * @return array<string, mixed>
     */
    public static function make(Account $account): array
    {
        $owner = $account->owner;

        return [
            'id' => $account->id,
            'name' => $account->name,
            'created_at' => $account->created_at,
            'owner' => $owner === null ? null : ['id' => $owner->id, 'name' => $owner->name],
        ];
    }
}
