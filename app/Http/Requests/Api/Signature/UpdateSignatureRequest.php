<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Signature;

use App\Support\Requests\Signature\SignatureRequestRules;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateSignatureRequest extends FormRequest
{
    /**
     * Another workspace's signature is not found; changing one is "Write posts"
     * (Social HQ, roles audit R-2), as in the app and the assistant.
     */
    public function authorize(): Response
    {
        if ($this->route('signature')->workspace_id !== $this->user()->currentWorkspace?->id) {
            return Response::denyAsNotFound();
        }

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
