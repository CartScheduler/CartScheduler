<?php

namespace App\Http\Requests;

use App\Models\UserVacation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserVacationRequest extends FormRequest
{
    public function prepareForValidation(): void
    {
        if ($this->exists('deletedVacations')) {
            $this->merge([
                'deletedVacations' => collect($this->input('deletedVacations', []))
                    ->filter(fn (mixed $row) => is_array($row) && $this->hasPersistedVacationId($row['id'] ?? null))
                    ->values()
                    ->all(),
            ]);
        }

        if ($this->exists('vacations')) {
            $this->merge([
                'vacations' => collect($this->input('vacations', []))
                    ->map(function (mixed $row) {
                        if (! is_array($row)) {
                            return $row;
                        }

                        if (! $this->vacationExists($row['id'] ?? null)) {
                            unset($row['id']);
                        }

                        return $row;
                    })
                    ->all(),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'user_id' => [
                'integer', 'exists:users,id', Rule::prohibitedIf($this->user()->role !== 'admin'),
            ],
            'vacations.*.id' => [
                'nullable',
                'integer',
                Rule::when(
                    fn () => $this->integer('user_id') && $this->user()->role === 'admin',
                    fn () => Rule::exists('user_vacations', 'id')->where('user_id', $this->integer('user_id')),
                    fn () => Rule::exists('user_vacations', 'id')->where('user_id', $this->user()->id),
                ),
            ],
            'vacations.*.start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:vacations.*.end_date'],
            'vacations.*.end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:vacations.*.start_date'],
            'vacations.*.description' => ['nullable', 'string', 'max:255'],
            'deletedVacations.*.id' => [
                'required',
                'integer',
                Rule::when(
                    fn () => $this->integer('user_id') && $this->user()->role === 'admin',
                    fn () => Rule::exists('user_vacations', 'id')->where('user_id', $this->integer('user_id')),
                    fn () => Rule::exists('user_vacations', 'id')->where('user_id', $this->user()->id),
                ),
            ],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    public function messages(): array
    {
        return [
            'user_id.prohibited' => "You cannot update another user's vacations",
            'vacations.*.id.exists' => 'Vacation ID is invalid',
            'vacations.*.start_date.required' => 'Start date is required',
            'vacations.*.end_date.required' => 'End date is required',
            'vacations.*.start_date.date' => 'Start date is not a date',
            'vacations.*.end_date.date' => 'End date is not a date',
            'vacations.*.start_date.before_or_equal' => 'Start date cannot be after the end date',
            'vacations.*.end_date.after_or_equal' => 'End date cannot be before the start date',
            'vacations.*.description.max' => 'Description is too long. Please keep it brief',
            'deletedVacations.*.id.exists' => 'Vacation ID is invalid',
        ];
    }

    private function hasPersistedVacationId(mixed $id): bool
    {
        return is_numeric($id) && (int) $id > 0;
    }

    private function vacationExists(mixed $id): bool
    {
        return $this->hasPersistedVacationId($id)
            && UserVacation::query()->whereKey((int) $id)->exists();
    }
}
