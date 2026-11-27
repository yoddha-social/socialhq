<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Http\Requests\Plan\Concerns\ResolvesPlanContext;
use App\SocialHq\Plan\ItemPosts;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Drops an item from the plan. When its post will still go out, the person chooses what happens to it: back to drafts, or kept scheduled (ItemPosts).
 */
class DropPlanItemRequest extends FormRequest
{
    use ResolvesPlanContext, AuthorizesPlanWork;

    public function authorize(): bool
    {
        $this->planItem();

        return $this->allowsPlanWork(PlanWork::Manage);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'posts' => ['nullable', 'string', Rule::in([ItemPosts::TO_DRAFTS, ItemPosts::KEEP])],
        ];
    }
}
