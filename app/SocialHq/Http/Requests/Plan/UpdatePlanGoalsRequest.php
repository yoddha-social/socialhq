<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Http\Requests\Plan\Concerns\ResolvesPlanContext;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The team's instructions for a month, which the AI planner follows.
 */
class UpdatePlanGoalsRequest extends FormRequest
{
    use AuthorizesPlanWork, ResolvesPlanContext;

    public function authorize(): bool
    {
        return $this->allowsPlanWork(PlanWork::Manage);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'goals' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
