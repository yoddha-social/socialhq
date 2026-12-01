<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ShowDisconnectImpactRequest extends FormRequest
{
    /**
     * Only those who may disconnect the channel ("Disconnect channels") see
     * what it would delete.
     */
    public function authorize(): Response
    {
        return Gate::inspect('disconnectAccounts', $this->user()->currentWorkspace);
    }

    /**
     * The channel is in the address; nothing is sent.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }
}
