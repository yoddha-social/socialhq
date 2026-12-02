<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\SocialHq\Http\Requests\Plan\ReviewDecisionRequest;
use App\SocialHq\Plan\ItemCopy;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The review of an item's copy: anyone working on the plan sends it for
 * review; approvers approve it or ask for changes.
 */
class ItemCopyReviewController extends Controller
{
    public function submit(Request $request, int $item): RedirectResponse
    {
        ItemCopy::submit(PlanAccess::item($request, $item, PlanWork::Copy), $request->user());

        return back()->with('flash.success', __('socialhq_production.flash.copy_submitted'));
    }

    public function approve(ReviewDecisionRequest $request, int $item): RedirectResponse
    {
        ItemCopy::approve(PlanAccess::item($request, $item, PlanWork::Approve), $request->user(), $request->validated('note'), (int) $request->validated('version_id'));

        return back()->with('flash.success', __('socialhq_production.flash.copy_approved'));
    }

    public function requestChanges(ReviewDecisionRequest $request, int $item): RedirectResponse
    {
        ItemCopy::requestChanges(PlanAccess::item($request, $item, PlanWork::Approve), $request->user(), (string) $request->validated('note'), (int) $request->validated('version_id'));

        return back()->with('flash.success', __('socialhq_production.flash.changes_requested'));
    }
}
