<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Members;

use App\Actions\Invite\CreateInvite;
use App\Http\Controllers\Controller;
use App\Models\Invite;
use App\Models\Workspace;
use App\SocialHq\Access\AccessLog;
use App\SocialHq\Access\MemberRoles;
use App\SocialHq\Members\InviteAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Resend" on a pending invite (roles audit 2026-12-01, R-1): a new secret and
 * 14 more days, sent to the same address; the old link stops working. Only
 * someone who could have sent the invite resends it.
 */
class InviteResendController extends Controller
{
    public function store(Request $request, string $invite): RedirectResponse
    {
        $workspace = $request->user()->currentWorkspace;

        abort_if($workspace === null, Response::HTTP_NOT_FOUND);
        $this->authorize('manageTeam', $workspace);

        /** @var Invite $found */
        $found = $workspace->invites()->whereKey($invite)->firstOrFail();
        $managesEvery = Workspace::query()->whereKey($found->workspaces ?? [])->get()
            ->every(fn (Workspace $listed): bool => $request->user()->can('manageTeam', $listed));

        abort_unless($managesEvery, Response::HTTP_NOT_FOUND);

        $role = InviteAccess::roleOf($found);

        if (! MemberRoles::mayAssign($request->user(), $workspace, $role)) {
            return back()->withErrors(['invite' => __('socialhq_roles.errors.above_your_access')]);
        }

        $wasExpired = $found->isExpired();
        CreateInvite::resend($found, $request->user());
        AccessLog::inviteResent($workspace, $found, $role, $wasExpired);

        session()->flash('flash.banner', __('socialhq_members.invites.resent', [
            'email' => $found->email,
            'days' => Invite::LIFETIME_DAYS,
        ]));
        session()->flash('flash.bannerStyle', 'success');

        return back();
    }
}
