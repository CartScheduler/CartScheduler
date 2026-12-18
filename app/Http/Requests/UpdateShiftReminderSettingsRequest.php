<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateShiftReminderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'send_at' => ['required', 'date_format:H:i'],
            'days_before' => ['required', 'integer', 'min:1', 'max:14'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'send_at.date_format' => 'Choose a time of day, such as 17:00.',
            'days_before.min' => 'Reminders go out at least 1 day before the shift.',
            'days_before.max' => 'Reminders go out at most 14 days before the shift.',
        ];
    }
}
