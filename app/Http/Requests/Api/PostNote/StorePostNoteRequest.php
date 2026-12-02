<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\PostNote;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePostNoteRequest extends FormRequest
{
    /**
     * Social HQ (roles audit R-3): whoever sees the post and whose role has
     * "Comment" writes a note, as in the app and the assistant.
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser($this->user());

        $gate->authorize('view', $this->route('post'));
        $gate->authorize('comment', $this->route('post')->workspace);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
        ];
    }
}
