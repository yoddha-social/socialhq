<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Requests\Members;

use App\Models\User;
use App\Models\Workspace;
use App\SocialHq\Access\Role;
use App\SocialHq\Members\TeamMembers;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add from your team" (roles audit 2026-12-01, R-7): a teammate of the
 * company who isn't in this workspace, and the role they get here. Whoever
 * may invite to the workspace may add; the role is checked against what they
 * may give in the controller (MemberRoles::mayAssign).
 */
class AddTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $workspace = $this->workspace();

        return $workspace !== null && $this->user()->can('inviteMember', $workspace);
    }

    public function workspace(): ?Workspace
    {
        return $this->user()?->currentWorkspace;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $workspace = $this->workspace();

        return [
            'user_id' => [
                'bail',
                'required',
                'uuid',
                function (string $attribute, mixed $value, Closure $fail) use ($workspace): void {
                    if (! TeamMembers::candidates($workspace)->whereKey($value)->exists()) {
                        $fail(__('socialhq_members.add.not_a_teammate'));
                    }
                },
            ],
            'role_id' => ['bail', 'required', 'uuid', Rule::exists('shq_roles', 'id')->where('account_id', $workspace->account_id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => __('socialhq_members.add.pick_person'),
            'user_id.uuid' => __('socialhq_members.add.not_a_teammate'),
            'role_id.required' => __('socialhq_roles.errors.role_missing'),
            'role_id.uuid' => __('socialhq_roles.errors.role_missing'),
            'role_id.exists' => __('socialhq_roles.errors.role_missing'),
        ];
    }

    public function member(): User
    {
        return User::query()->findOrFail($this->validated('user_id'));
    }

    public function role(): Role
    {
        return Role::query()->forAccount($this->workspace()->account_id)->findOrFail($this->validated('role_id'));
    }
}
