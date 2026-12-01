<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Post;

use App\Support\Requests\Post\PostRequestRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePostsRequest extends FormRequest
{
    /**
     * Social HQ (roles audit R-2): the same "Write posts" the app and the
     * assistant ask, before anything is validated.
     */
    public function authorize(): Response
    {
        return Gate::inspect('createPost', $this->user()->currentWorkspace);
    }

    public function rules(): array
    {
        return PostRequestRules::batch($this->user()->currentWorkspace);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return PostRequestRules::messages();
    }
}
