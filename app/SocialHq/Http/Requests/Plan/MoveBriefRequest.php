<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Production\BriefStage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A card dropped on the production board: its new column and the order of
 * the cards in that column, the moved card included. A move into a decided
 * column carries the round the card showed, so a newer round isn't decided
 * unseen.
 */
class MoveBriefRequest extends FormRequest
{
    /**
     * Moving cards is creative work or a review decision; which cards the
     * person may move is ProductionBoard's per-brief check.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $user?->currentWorkspace;

        if ($workspace !== null && ! PlanAccess::canWorkOnCreatives($user, $workspace) && ! PlanAccess::canApprove($user, $workspace)) {
            throw new AuthorizationException(PlanAccess::refusal(PlanWork::Creative, $workspace));
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::enum(BriefStage::class)],
            'ordered_ids' => ['required', 'array', 'max:500'],
            'ordered_ids.*' => ['integer', 'distinct'],
            'round' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
