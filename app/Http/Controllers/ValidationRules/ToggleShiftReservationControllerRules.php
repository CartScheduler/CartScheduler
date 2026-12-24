<?php

namespace App\Http\Controllers\ValidationRules;

use App\Actions\GetMaxShiftReservationDateAllowed;
use App\Actions\ValidateVolunteerIsAllowedToBeRosteredAction;
use App\Models\Location;
use App\Models\Shift;
use App\Models\ShiftUser;
use App\Models\User;
use App\Settings\GeneralSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

readonly class ToggleShiftReservationControllerRules
{
    public function __construct(
        private GetMaxShiftReservationDateAllowed $getMaxShiftReservationDateAllowed,
        private ValidateVolunteerIsAllowedToBeRosteredAction $validateVolunteerIsAllowedToBeRosteredAction,
        private GeneralSettings $settings,
    ) {}

    // TODO Can this be migrated to a FormRequest class?
    public function execute(User $user, array $data, bool $isAdmin = false): array
    {
        // The rules below need a real date. A date with a time and an offset could fall on another day here.
        Validator::make($data, ['date' => ['required', 'date_format:Y-m-d']])->validate();
        $shiftDate = CarbonImmutable::parse($data['date']);
        // englishDayOfWeek, not dayName: dayName is translated, and the column names are in English.
        $dayOfWeek = 'day_'.strtolower($shiftDate->englishDayOfWeek);

        return [
            'location' => [
                'bail',
                'required',
                'integer',
                Rule::exists('locations', 'id')
                    ->where('is_enabled', true),
            ],
            'shift' => [
                'bail',
                'required',
                'integer',
                Rule::exists('shifts', 'id')
                    ->where('is_enabled', true)
                    ->where($dayOfWeek, true),
                Rule::when($data['do_reserve'] === true,
                    [
                        Rule::unique('shift_user', 'shift_id')
                            ->where('user_id', (int) $user->id)
                            ->where('shift_date', $shiftDate->toDateString()),
                    ],
                    [
                        Rule::exists('shift_user', 'shift_id')
                            ->where('user_id', (int) $user->id)
                            ->where('shift_date', $shiftDate->toDateString()),
                    ],
                ),
                function (string $attribute, mixed $value, Closure $fail) use ($user, $data, $shiftDate, $isAdmin) {
                    // only validate if adding a shift
                    if (! $data['do_reserve']) {
                        return;
                    }

                    $this->isShiftRunningOnDate($shiftDate, $data['shift'], $fail);
                    $this->isOverlappingShift($user, $shiftDate, $data['shift'], $isAdmin, $fail);
                    $this->isUserAllowedToReserveShifts($user, $shiftDate, $data['shift'], $fail);
                    $this->isUserActive($user, $data, $fail);
                    $this->isVolunteerOnHoliday($user, $shiftDate, $isAdmin, $fail);
                },
            ],
            'do_reserve' => ['required', 'boolean'],
            'date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
                // 'before_or_equal:last day of next month zulu',
                function (string $attribute, mixed $value, Closure $fail) use ($data, $isAdmin) {
                    // only validate if adding a shift
                    if ($isAdmin || ! $data['do_reserve']) {
                        return;
                    }
                    $date = Carbon::createFromFormat('Y-m-d', $value);
                    if (is_null($date)) {
                        $fail("Invalid date. $value");
                    }
                    $this->isShiftInAllowedPeriod($date, $fail);
                },
            ],
        ];
    }

    private function isOverlappingShift(
        User $user,
        CarbonImmutable $shiftDate,
        int $shiftId,
        bool $isAdmin,
        Closure $fail
    ): void {
        $userShiftsOnDate = Shift::select('shifts.*')
            ->with([
                'location' => fn (BelongsTo $query) => $query
                    ->select(['id', 'name'])
                    ->where('is_enabled', true),
            ])
            ->join(table: 'locations', first: fn (JoinClause $query) => $query
                ->on('locations.id', '=', 'shifts.location_id')
                ->where('locations.is_enabled', true)
            )
            ->rightJoin(table: 'shift_user', first: fn (JoinClause $query) => $query
                ->on('shift_user.shift_id', '=', 'shifts.id')
                ->where('shift_user.user_id', $user->id)
                ->where('shift_user.shift_date', $shiftDate->toDateString())
            )
            ->where('shifts.is_enabled', true)
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_from')
                ->orWhere('shifts.available_from', '<=', $shiftDate->toDateString())
            )
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_to')
                ->orWhere('shifts.available_to', '>=', $shiftDate->toDateString())
            )
            ->tap(fn (Builder $query) => match ($shiftDate->dayOfWeekIso) {
                1 => $query->where('shifts.day_monday', true),
                2 => $query->where('shifts.day_tuesday', true),
                3 => $query->where('shifts.day_wednesday', true),
                4 => $query->where('shifts.day_thursday', true),
                5 => $query->where('shifts.day_friday', true),
                6 => $query->where('shifts.day_saturday', true),
                7 => $query->where('shifts.day_sunday', true),
            })
            ->get();

        $requestedShift = Shift::find($shiftId);
        $requestedShiftPeriod = CarbonPeriod::create(
            $shiftDate->setTimeFrom($requestedShift->start_time),
            $shiftDate->setTimeFrom($requestedShift->end_time),
        );

        /** @var Shift $overlappingShift */
        $overlappingShift = $userShiftsOnDate->first(
            fn (Shift $currentShift) => $requestedShiftPeriod->overlaps(
                CarbonPeriod::create(
                    $shiftDate->setTimeFrom($currentShift->start_time),
                    $shiftDate->setTimeFrom($currentShift->end_time),
                ),
            ),
        );

        if ($overlappingShift) {
            $start = $shiftDate->setTimeFrom($overlappingShift->start_time)->format('h:i a');
            $end = $shiftDate->setTimeFrom($overlappingShift->end_time)->format('h:i a');
            $message = $isAdmin
                ? "Sorry, $user->name is already on a shift that overlaps this shift at {$overlappingShift->location->name} between $start and $end."
                : "Sorry, you're already assigned to shift at this time\n{$overlappingShift->location->name} - $overlappingShift->start_time and $overlappingShift->end_time.";

            $fail($message);
        }
    }

    /**
     * @throws RuntimeException
     */
    private function isUserAllowedToReserveShifts(
        User $user,
        CarbonImmutable $shiftDate,
        int $shiftId,
        Closure $fail
    ): void {
        $location = Location::whereRelation('shifts', 'id', $shiftId)->first();
        if (! $location) {
            throw new RuntimeException('Location not found for shift');
        }
        if (! $location->requires_brother) {
            return;
        }

        $shiftUsers = ShiftUser::with([
            'user' => fn (BelongsTo $query) => $query
                ->select(['id', 'gender']),
        ])
            ->where('shift_id', $shiftId)
            ->where('shift_date', $shiftDate->toDateString())
            ->get();

        if ($shiftUsers->count() < $location->max_volunteers - 1) {
            // not enough volunteers to require a brother
            return;
        }

        $currentVolunteers = $shiftUsers->map(fn (ShiftUser $shiftUser) => $shiftUser->user);
        $isAllowed = $this->validateVolunteerIsAllowedToBeRosteredAction->execute($location, $user,
            $currentVolunteers);
        if (is_string($isAllowed)) {
            $fail($isAllowed);
        }
    }

    private function isShiftInAllowedPeriod(Carbon $shiftDate, Closure $fail): void
    {
        $maxShiftReservationDateAllowed = $this->getMaxShiftReservationDateAllowed->execute();
        if ($shiftDate->isAfter($maxShiftReservationDateAllowed)) {
            $fail($this->getMaxShiftReservationDateAllowed->getFailMessage());
        }
    }

    /**
     * A volunteer cannot book a shift during their own Holiday. Admins may still assign them (they get a warning
     * in the UI instead), and the check only applies while volunteers can see and edit their Holidays.
     */
    private function isVolunteerOnHoliday(User $user, CarbonImmutable $shiftDate, bool $isAdmin, Closure $fail): void
    {
        if ($isAdmin || ! $this->settings->enableUserAvailability) {
            return;
        }

        $isOnHoliday = $user->vacations()
            ->whereDate('start_date', '<=', $shiftDate->toDateString())
            ->whereDate('end_date', '>=', $shiftDate->toDateString())
            ->exists();

        if ($isOnHoliday) {
            $fail("Sorry, you're on holiday on this date. If your holiday has changed, update it on your availability page first.");
        }
    }

    /**
     * A shift only runs between its available_from and available_to dates. The calendar hides it on other dates, so
     * this stops a booking sent for one directly.
     */
    private function isShiftRunningOnDate(CarbonImmutable $shiftDate, int $shiftId, Closure $fail): void
    {
        $shift = Shift::find($shiftId);
        $date = $shiftDate->toDateString();

        $availableFrom = $shift?->available_from ? Carbon::parse($shift->available_from)->toDateString() : null;
        $availableTo = $shift?->available_to ? Carbon::parse($shift->available_to)->toDateString() : null;

        if (($availableFrom && $availableFrom > $date) || ($availableTo && $availableTo < $date)) {
            $fail('This shift does not run on that date.');
        }
    }

    private function isUserActive(User $user, array $data, Closure $fail): void
    {
        if (! $data['do_reserve'] || ! isset($data['user'])) {
            // test only if there is a 'user' key (admin-only feature) and adding to a shift
            return;
        }
        if (! $user->is_enabled) {
            $fail("Sorry, $user->name has been disabled. You cannot reserve a shift for them.");
        }
    }
}
