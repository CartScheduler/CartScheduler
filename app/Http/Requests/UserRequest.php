<?php

namespace App\Http\Requests;

use App\Actions\GetUserValidationUtils;
use App\Models\User;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @throws BindingResolutionException
     */
    public function prepareForValidation(): void
    {
        $validationUtils = app()->make(GetUserValidationUtils::class);

        $preparedData = $validationUtils->prepare($this->all());

        // A request without a spouse must leave the existing link alone, rather than detaching it
        if (! $this->exists('spouse_id') && $preparedData['spouse_id'] === null) {
            unset($preparedData['spouse_id']);
        }

        $this->merge($preparedData);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $validationUtils = app()->make(GetUserValidationUtils::class);
        $rules = $validationUtils->rules();

        $rules['email'][] = Rule::unique('users')->ignore($this->get('id'));
        $rules['is_enabled'][] = ['boolean'];
        $rules['receives_notification_emails'] = ['sometimes', 'boolean'];

        // Resubmitting the spouse already attached to this user is not a conflict
        $rules['spouse_id'] = array_map(
            fn (mixed $rule) => $rule === 'unique:users,spouse_id'
                ? Rule::unique('users', 'spouse_id')->ignore($this->get('id'))
                : $rule,
            $rules['spouse_id'],
        );

        return $rules;
    }

    public function after(): array
    {
        return [
            (app()->make(GetUserValidationUtils::class))->extraValidation($this->isPrecognitive()),
            $this->protectSettingsUserAccess(...),
        ];
    }

    /**
     * A settings user's sign-in email and access can only be changed by another settings user. Otherwise a regular
     * admin could change the email to one they control and reset the password, or remove the user's access.
     */
    protected function protectSettingsUserAccess(Validator $validator): void
    {
        $editedUser = $this->route('user');

        if (! $editedUser instanceof User || $this->user()->can('updateAccess', $editedUser)) {
            return;
        }

        $labels = [
            'email' => 'email',
            'role' => 'role',
            'is_enabled' => 'account status',
            'is_unrestricted' => 'system access',
        ];

        $current = [
            'email' => strtolower((string) $editedUser->email),
            'role' => $editedUser->role,
            'is_enabled' => (bool) $editedUser->is_enabled,
            'is_unrestricted' => (bool) $editedUser->is_unrestricted,
        ];

        foreach ($current as $field => $currentValue) {
            if (! $this->has($field)) {
                continue;
            }
            $newValue = is_bool($currentValue) ? $this->boolean($field) : (string) $this->input($field);
            if ($newValue !== $currentValue) {
                $validator->errors()->add($field, "You are not authorised to change $labels[$field] for this user.");
            }
        }
    }

    public function messages(): array
    {
        $formatMsg = 'Please use the format 04xx xxx xxx';

        return [
            'mobile_phone.regex' => "The mobile phone can contain only numbers and spaces. $formatMsg",
            'mobile_phone.min' => $formatMsg,
            'mobile_phone.max' => $formatMsg,
            'spouse_id.unique' => "The 'spouse' has already been attached to another user",
            'name.not_regex' => 'The name must be on one line.',
        ];
    }
}
