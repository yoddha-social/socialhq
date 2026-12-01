<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Post;

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Support\Requests\Post\PostRequestRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class StorePostRequest extends FormRequest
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
        return PostRequestRules::store($this->user()->currentWorkspace, $this->all());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return PostRequestRules::messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return PostRequestRules::attributes();
    }

    /**
     * @return Collection<int, Platform>
     */
    public function selectedPlatforms(): Collection
    {
        return PostRequestRules::selectedAccounts($this->user()->currentWorkspace, $this->all())
            ->map(fn (SocialAccount $account): Platform => $account->platform)
            ->values();
    }
}
