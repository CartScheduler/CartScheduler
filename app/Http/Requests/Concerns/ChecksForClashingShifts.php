<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Carbon;

/**
 * Refuses a location whose enabled shifts would run at the same time on the same day.
 */
trait ChecksForClashingShifts
{
    private const array WEEKDAY_COLUMNS = [
        Carbon::SUNDAY => 'day_sunday',
        Carbon::MONDAY => 'day_monday',
        Carbon::TUESDAY => 'day_tuesday',
        Carbon::WEDNESDAY => 'day_wednesday',
        Carbon::THURSDAY => 'day_thursday',
        Carbon::FRIDAY => 'day_friday',
        Carbon::SATURDAY => 'day_saturday',
    ];

    protected function checkForClashingShifts(Validator $validator): void
    {
        // Times and dates can only be compared once they are known to be valid.
        if ($validator->errors()->has('shifts') || $validator->errors()->has('shifts.*')) {
            return;
        }

        $enabledShifts = array_filter($this->input('shifts', []), static fn (array $shift): bool => (bool) ($shift['is_enabled'] ?? false));

        foreach ($enabledShifts as $index => $shift) {
            foreach ($enabledShifts as $otherIndex => $otherShift) {
                if ($index === $otherIndex || ! $this->shiftsClash($shift, $otherShift)) {
                    continue;
                }

                $startTime = substr($otherShift['start_time'], 0, 5);
                $endTime = substr($otherShift['end_time'], 0, 5);
                $validator->errors()->add("shifts.$index.start_time", "There is an active shift that conflicts with this shift between $startTime and $endTime. Only one shift per timeslot can be enabled.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $shift
     * @param  array<string, mixed>  $otherShift
     */
    private function shiftsClash(array $shift, array $otherShift): bool
    {
        return $shift['start_time'] < $otherShift['end_time']
            && $shift['end_time'] > $otherShift['start_time']
            && $this->runOnSameDay($shift, $otherShift);
    }

    /**
     * Whether there is a date that both shifts run on. A shift without a from or to date is open-ended on that side, and
     * both dates are included, as in Shift::runningOn().
     *
     * @param  array<string, mixed>  $shift
     * @param  array<string, mixed>  $otherShift
     */
    private function runOnSameDay(array $shift, array $otherShift): bool
    {
        $sharedWeekdays = array_filter(
            self::WEEKDAY_COLUMNS,
            static fn (string $column): bool => ($shift[$column] ?? false) && ($otherShift[$column] ?? false),
        );

        $fromDates = array_filter([$shift['available_from'] ?? null, $otherShift['available_from'] ?? null]);
        $toDates = array_filter([$shift['available_to'] ?? null, $otherShift['available_to'] ?? null]);
        if ($sharedWeekdays === [] || $fromDates === [] || $toDates === []) {
            return $sharedWeekdays !== [];
        }

        // Y-m-d dates sort as text. Seven days in a row cover every weekday, so there is no need to look further.
        $lastDate = min($toDates);
        $date = Carbon::parse(max($fromDates));
        for ($day = 0; $day < 7 && $date->toDateString() <= $lastDate; $day++, $date->addDay()) {
            if (isset($sharedWeekdays[$date->dayOfWeek])) {
                return true;
            }
        }

        return false;
    }
}
