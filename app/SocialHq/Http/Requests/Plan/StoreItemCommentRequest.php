<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Plan;

use App\SocialHq\Http\Requests\Plan\Concerns\AuthorizesPlanWork;
use App\SocialHq\Plan\PlanWork;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A comment in an item's review thread, about the current copy, the current
 * creative round, or the item in general.
 */
class StoreItemCommentRequest extends FormRequest
{
    use AuthorizesPlanWork;

    public function authorize(): bool
    {
        return $this->allowsPlanWork(PlanWork::Comment);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'about' => ['nullable', Rule::in(['copy', 'creative'])],
        ];
    }
}
