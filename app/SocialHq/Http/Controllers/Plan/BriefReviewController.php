<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\SocialHq\Http\Requests\Plan\ReviewDecisionRequest;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Production\Brief;
use App\SocialHq\Production\BriefRounds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The review of a brief's creative: the current round is sent for review;
 * approvers approve it (the final creative) or ask for changes, and reopen
 * an approved creative to have it replaced.
 */
class BriefReviewController extends Controller
{
    public function submit(Request $request, int $item): RedirectResponse
    {
        BriefRounds::submit($this->brief($request, $item), $request->user());

        return back()->with('flash.success', __('socialhq_production.flash.creative_submitted'));
    }

    public function approve(ReviewDecisionRequest $request, int $item): RedirectResponse
    {
        BriefRounds::approve($this->brief($request, $item, approve: true), $request->user(), $request->validated('note'), (int) $request->validated('round'));

        return back()->with('flash.success', __('socialhq_production.flash.creative_approved'));
    }

    public function requestChanges(ReviewDecisionRequest $request, int $item): RedirectResponse
    {
        BriefRounds::requestChanges($this->brief($request, $item, approve: true), $request->user(), (string) $request->validated('note'), (int) $request->validated('round'));

        return back()->with('flash.success', __('socialhq_production.flash.changes_requested'));
    }

    /**
     * Reopen the approved creative so new files can replace it (approvers).
     */
    public function reopen(Request $request, int $item): RedirectResponse
    {
        BriefRounds::reopen($this->brief($request, $item, approve: true), $request->user());

        return back()->with('flash.success', __('socialhq_production.flash.creative_reopened'));
    }

    private function brief(Request $request, int $item, bool $approve = false): Brief
    {
        return PlanAccess::item($request, $item, $approve ? PlanWork::Approve : PlanWork::Creative)->brief ?? abort(Response::HTTP_NOT_FOUND);
    }
}
