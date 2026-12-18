<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Http\Controllers\Concerns\EnsuresAllowedSettingsUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAllowedSettingsUsersRequest extends FormRequest
{
    use EnsuresAllowedSettingsUser;

    /**
     * Checked here rather than in the controller, so an admin who is not a settings user is turned away before their
     * input is validated.
     */
    public function authorize(): bool
    {
        $this->ensureAllowedSettingsUser($this);

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'allowedSettingsUsers' => ['required', 'array', 'min:1'],
            'allowedSettingsUsers.*' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', Role::Admin->value)
                    ->where('is_enabled', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allowedSettingsUsers.required' => 'Choose at least one settings user',
            'allowedSettingsUsers.min' => 'Choose at least one settings user',
            'allowedSettingsUsers.*.exists' => 'Settings users must be enabled admins',
        ];
    }
}
