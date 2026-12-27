<?php

namespace App\Http\Requests;

use App\Actions\SanitiseRichText;
use App\Http\Requests\Concerns\ChecksForClashingShifts;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLocationRequest extends FormRequest
{
    use ChecksForClashingShifts;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Force the location id to be the same as the location id in the route
        $locationId = $this->route('location')->id;
        $shifts = collect($this->get('shifts', []));
        $shifts = $shifts->map(function (array $shift) use ($locationId) {
            $shift['location_id'] = $locationId;
            // convert undefined to null so it can update in the database
            $shift['available_from'] = $shift['available_from'] ?? null;
            $shift['available_to'] = $shift['available_to'] ?? null;

            return $shift;
        });
        $this->merge([
            'shifts' => $shifts->toArray(),
            // The editor is a UI, not a boundary: this endpoint accepts whatever
            // markup is posted, and the result is rendered with `v-html` on every
            // volunteer's dashboard.
            'description' => app(SanitiseRichText::class)->execute($this->get('description')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxVolunteers = config('cart-scheduler.max_volunteers_per_location');

        return [
            'name' => ['required', 'string', 'max:190'],
            'description' => ['required', 'string', 'max:4000000000'],
            'min_volunteers' => ['required', 'integer', 'lte:max_volunteers', 'min:0'],
            'max_volunteers' => ['required', 'integer', 'gte:min_volunteers', "max:$maxVolunteers"],
            'requires_brother' => ['boolean'],
            'latitude' => ['nullable', 'numeric', 'min:-90', 'max:90.999999999999'],
            'longitude' => ['nullable', 'numeric', 'min:-180', 'max:180.999999999999'],
            'is_enabled' => ['nullable', 'boolean'],
            'shifts' => ['array'],
            'shifts.*.id' => ['filled', 'integer'],
            'shifts.*.location_id' => ['required', 'integer'],
            'shifts.*.day_monday' => ['boolean'],
            'shifts.*.day_tuesday' => ['boolean'],
            'shifts.*.day_wednesday' => ['boolean'],
            'shifts.*.day_thursday' => ['boolean'],
            'shifts.*.day_friday' => ['boolean'],
            'shifts.*.day_saturday' => ['boolean'],
            'shifts.*.day_sunday' => ['boolean'],
            'shifts.*.start_time' => ['required', 'date_format:H:i:s', 'before_or_equal:shifts.*.end_time'],
            'shifts.*.end_time' => ['required', 'date_format:H:i:s', 'after_or_equal:shifts.*.start_time'],
            'shifts.*.available_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:shifts.*.available_to'],
            'shifts.*.available_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:shifts.*.available_from'],
            'shifts.*.is_enabled' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [$this->checkForClashingShifts(...)];
    }

    public function messages(): array
    {
        $formatMsg = 'Please use the format 04xx xxx xxx';

        return [
            'mobile_phone.regex' => "The mobile phone can contain only numbers and spaces. $formatMsg",
            'mobile_phone.min' => $formatMsg,
            'mobile_phone.max' => $formatMsg,
            'shifts.*.start_time.date_format' => 'Please use the format HH:mm:ss',
            'shifts.*.end_time.date_format' => 'Please use the format HH:mm:ss',
            'shifts.*.start_time.before_or_equal' => "The 'start' time must be before the 'end' time.",
            'shifts.*.end_time.after_or_equal' => "The 'end' time must be after the 'start' time. ",
            'shifts.*.available_from.date_format' => "The 'available from' date must be a valid date and time",
            'shifts.*.available_to.date_format' => "The 'available to' date must be a valid date and time",
            'shifts.*.available_from.before_or_equal' => "The 'available from' date must be before or the same as the 'available to' date",
            'shifts.*.available_to.after_or_equal' => "The 'available to' date must be after or the same the 'available from' date",
        ];
    }
}
