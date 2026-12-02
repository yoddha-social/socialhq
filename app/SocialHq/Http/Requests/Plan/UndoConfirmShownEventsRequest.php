<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Undo for "Confirm all shown": the dates that batch confirmed and when.
 */
class UndoConfirmShownEventsRequest extends FormRequest
{
    use AuthorizesPlanWork;

    public function authorize(): bool
    {
        return $this->allowsPlanWork(PlanWork::Approve);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'at' => ['required', 'date'],
        ];
    }
}
