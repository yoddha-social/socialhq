<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirming an event's date: the name and dates the approver saw, so a
 * date that changed since (an edit, an import) is never confirmed unseen.
 */
class VerifyCalendarEventRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
