<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan\Concerns;

use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A planning form's authorize(): the same check its action makes, so a
 * refusal comes before validation and uploads (audit BE-20), with the
 * message that says what is missing. On a route with an {item}, the check is
 * for that item (copy on items the person owns, creatives on briefs assigned
 * to them).
 */
trait AuthorizesPlanWork
{
    protected function allowsPlanWork(PlanWork $work): bool
    {
        $user = $this->user();
        $workspace = $user?->currentWorkspace;

        abort_if($workspace === null, Response::HTTP_NOT_FOUND);

        $itemId = $this->route('item');
        $item = $itemId === null ? null : PlanAccess::findItem($workspace, (int) $itemId);
        $allowed = $item === null
            ? PlanAccess::allows($user, $workspace, $work)
            : PlanAccess::allowsOn($user, $item, $work);

        if (! $allowed) {
            throw new AuthorizationException($item === null ? PlanAccess::refusal($work, $workspace) : PlanAccess::refusalOn($user, $item, $work));
        }

        return true;
    }
}
