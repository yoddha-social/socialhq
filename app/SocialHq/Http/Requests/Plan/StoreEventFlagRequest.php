<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A team member flags a date for the brand's approvers, saying what looks wrong.
 */
class StoreEventFlagRequest extends FormRequest
{
    use AuthorizesPlanWork;

    public function authorize(): bool
    {
        return $this->allowsPlanWork(PlanWork::Copy);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'max:500'],
        ];
    }
}
