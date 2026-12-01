<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Signature;

use App\Support\Requests\Signature\SignatureRequestRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSignatureRequest extends FormRequest
{
    /**
     * Social HQ (roles audit R-2): the same "Write posts" the app and the
     * assistant ask, before anything is validated.
     */
    public function authorize(): Response
    {
        return Gate::inspect('createPost', $this->user()->currentWorkspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return SignatureRequestRules::rules();
    }
}
