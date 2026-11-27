<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Http\Controllers\Controller;
use App\SocialHq\Ai\AiResponses;
use App\SocialHq\Ai\AiTask;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Production\Ai\DraftBrief;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * "Draft brief with AI": returns a draft for the page to fill in; saving
 * stays with the person.
 */
class BriefAiController extends Controller
{
    public function __invoke(Request $request, int $item): JsonResponse
    {
        $planItem = PlanAccess::item($request, $item, PlanWork::Creative);
        $brief = $planItem->brief ?? abort(Response::HTTP_NOT_FOUND);

        if (($refusal = AiResponses::refusal(AiTask::Write, $request->user(), $planItem->workspace)) !== null) {
            return $refusal;
        }

        try {
            $draft = DraftBrief::execute($brief, $request->user());
        } catch (Throwable $exception) {
            // A reply the SDK can't parse (or any other failure of the call) is a failed draft, not a 500.
            return AiResponses::failed($exception, __('socialhq_production.brief.ai_failed'));
        }

        if ($draft === null) {
            return response()->json(['message' => __('socialhq_production.brief.ai_failed')], Response::HTTP_BAD_GATEWAY);
        }

        return response()->json($draft);
    }
}
