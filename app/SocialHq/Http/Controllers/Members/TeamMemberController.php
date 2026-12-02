<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\SocialHq\Access\MemberRoles;
use App\SocialHq\Http\Requests\Members\AddTeamMemberRequest;
use App\SocialHq\Members\MemberRemoval;
use App\SocialHq\Members\MemberWork;
use App\SocialHq\Members\TeamMembers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Settings › Members, Social HQ side (roles audit 2026-12-01): add a teammate
 * from another workspace of the company without an invite (R-7), and the work
 * a member holds here, shown before their access changes (R-17).
 */
class TeamMemberController extends Controller
{
    public function store(AddTeamMemberRequest $request): RedirectResponse
    {
        $workspace = $request->workspace();
        $member = $request->member();
        $role = $request->role();

        if (! MemberRoles::mayAssign($request->user(), $workspace, $role)) {
            return back()->withErrors(['role_id' => __('socialhq_roles.errors.above_your_access')]);
        }

        TeamMembers::add($workspace, $member, $role);

        session()->flash('flash.banner', __('socialhq_members.add.added', ['name' => $member->name, 'role' => $role->name]));
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }

    /**
     * What a member of the current workspace holds here: for whoever manages
     * members, before changing their role or removing them.
     */
    public function work(Request $request, string $user): JsonResponse
    {
        $workspace = $request->user()->currentWorkspace;

        abort_if($workspace === null, 404);
        $this->authorize('manageTeam', $workspace);

        $member = $workspace->members()->whereKey(Str::lower($user))->first();

        abort_unless($member instanceof User, 404);

        return response()->json([
            ...MemberWork::of($workspace, $member),
            // Removing them here would delete their account, which only the owner or an Admin does.
            'deletes_account' => MemberRemoval::deletesAccount($workspace, $member),
            'may_delete_account' => MemberRemoval::mayDeleteAccounts($request->user(), $workspace),
        ]);
    }
}
