<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\RoleAccess;
use App\SocialHq\Members\MemberApiKeys;
use App\SocialHq\Members\MemberWork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everyone who holds a role, in every workspace of the company, with the work
 * each holds there (MemberWork) and their API keys: shown before the owner
 * deletes the role and moves them, or switches off "Manage API keys" on it
 * (roles audit 2026-12-01, R-17, R-19). The owner's alone, like role changes.
 */
class RoleWorkController extends Controller
{
    public function show(Request $request, string $role): JsonResponse
    {
        abort_unless(RoleAccess::mayManage($request->user()), Response::HTTP_FORBIDDEN, __('socialhq_roles.errors.owner_only'));

        $found = RoleAccess::find($request->user(), $role);
        $ownerId = $request->user()->account?->owner_id;
        $workspaces = Workspace::query()->where('account_id', $found->account_id)->get()->keyBy('id');

        $people = User::query()
            ->with('avatarMedia')
            ->join('user_workspace', 'user_workspace.user_id', '=', 'users.id')
            ->whereIn('user_workspace.workspace_id', $workspaces->keys()->all())
            ->where('user_workspace.shq_role_id', $found->id)
            ->when($ownerId !== null, fn (Builder $query): Builder => $query->where('users.id', '!=', $ownerId))
            ->orderBy('users.name')
            ->get(['users.*', 'user_workspace.workspace_id as membership_workspace_id'])
            ->map(function (User $person) use ($workspaces): array {
                $workspace = $workspaces->get($person->getAttribute('membership_workspace_id'));

                return [
                    'id' => $person->id,
                    'name' => $person->name,
                    'photo_url' => $person->photo_url,
                    'workspace_id' => $workspace->id,
                    'workspace' => $workspace->name,
                    'work' => MemberWork::of($workspace, $person),
                ];
            })
            ->sortBy([['name', 'asc'], ['workspace', 'asc']])
            ->values();

        return response()->json([
            'people' => $people->all(),
            'api_keys' => MemberApiKeys::countForRole($found),
        ]);
    }
}
