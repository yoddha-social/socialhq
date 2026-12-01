<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\SocialHq\Http\Requests\Plan\UpdatePlanGoalsRequest;
use App\SocialHq\Plan\ContentPlan;
use App\SocialHq\Plan\ItemStatus;
use App\SocialHq\Plan\OwnWork;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanMonth;
use App\SocialHq\Plan\PlanPage;
use App\SocialHq\Plan\PlanStatus;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A brand's content plan for one month: the page, the team's goals, sending
 * it for review and approving it. The plan row is created on the first
 * write, never on view.
 */
class PlanController extends Controller
{
    public function show(Request $request, ?string $month = null): Response
    {
        $workspace = PlanAccess::workspace($request);

        return Inertia::render('socialhq/plan/Month', PlanPage::props($request->user(), $workspace, PlanMonth::parse($month, $request->user())));
    }

    public function updateGoals(UpdatePlanGoalsRequest $request, string $month): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Manage);

        PlanMonth::findOrCreate($workspace, PlanMonth::parse($month, $request->user()), $request->user())
            ->update(['goals' => $request->validated('goals')]);

        return back();
    }

    /**
     * Draft → in review, by anyone who works on the plan. The plan row is
     * locked, like approving: two sends at once record one submitter.
     */
    public function submit(Request $request, string $month): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Manage);
        $found = PlanMonth::find($workspace, PlanMonth::parse($month, $request->user()));

        DB::transaction(function () use ($found, $request): void {
            $plan = $found === null ? null : ContentPlan::query()->lockForUpdate()->find($found->id);

            $this->ensureHasPlannedItems($plan);

            if ($plan->status === PlanStatus::Draft) {
                $plan->forceFill(['status' => PlanStatus::InReview, 'submitted_at' => now(), 'submitted_by' => $request->user()->id])->save();
            }
        });

        return back()->with('flash.success', __('socialhq_plan.review.sent'));
    }

    /**
     * Approvers only, once every AI suggestion on a coming day was accepted or dropped and no
     * AI draft is running (it would add suggestions to the approved plan).
     * The plan row is locked, so a run finishing at the same moment waits.
     */
    public function approve(Request $request, string $month): RedirectResponse
    {
        $workspace = PlanAccess::workspace($request, PlanWork::Approve);
        $found = PlanMonth::find($workspace, PlanMonth::parse($month, $request->user()));

        DB::transaction(function () use ($found, $request, $workspace): void {
            $plan = $found === null ? null : ContentPlan::query()->lockForUpdate()->find($found->id);

            $this->ensureHasPlannedItems($plan);

            if ($plan->status !== PlanStatus::Approved && OwnWork::isOwnPlan($plan, $request->user()) && ! OwnWork::exempt($request->user(), $workspace)) {
                throw ValidationException::withMessages(['plan' => OwnWork::refusal()]);
            }

            if ($plan->isGenerating()) {
                throw ValidationException::withMessages(['plan' => __('socialhq_plan.errors.generating')]);
            }

            if ($plan->hasOpenSuggestions(PlanMonth::today($request->user()))) {
                throw ValidationException::withMessages(['plan' => __('socialhq_plan.errors.open_suggestions')]);
            }

            if ($plan->status !== PlanStatus::Approved) {
                $plan->forceFill([
                    'status' => PlanStatus::Approved,
                    'approved_at' => now(),
                    'approved_by' => $request->user()->id,
                    'submitted_at' => $plan->submitted_at ?? now(),
                    'submitted_by' => $plan->submitted_by ?? $request->user()->id,
                ])->save();
            }
        });

        return back()->with('flash.success', __('socialhq_plan.review.approved'));
    }

    /**
     * @phpstan-assert ContentPlan $plan
     */
    private function ensureHasPlannedItems(?ContentPlan $plan): void
    {
        if ($plan === null || ! $plan->items()->where('status', ItemStatus::Planned)->exists()) {
            throw ValidationException::withMessages(['plan' => __('socialhq_plan.errors.empty_plan')]);
        }
    }
}
