<?php

namespace App\Actions;

use App\Data\DailyShiftCountData;
use App\Models\Shift;
use App\Models\ShiftUser;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Support\Collection;
use stdClass;

/**
 * How full each day is, for the calendar and the dashboard chart, so that both always show the same numbers.
 */
class GetDailyShiftCounts
{
    /**
     * Counts only shifts that run on the day, and only the volunteers on those shifts. Every date in the range is
     * included, even without shifts or volunteers.
     *
     * @param  string  $startDate  YYYY-MM-DD
     * @param  string  $endDate  YYYY-MM-DD
     * @return Collection<string, DailyShiftCountData> Keyed by date
     */
    public function execute(string $startDate, string $endDate): Collection
    {
        $shifts = Shift::query()
            ->select('shifts.*', 'locations.max_volunteers')
            ->join('locations', 'locations.id', '=', 'shifts.location_id')
            ->where('shifts.is_enabled', true)
            ->where('locations.is_enabled', true)
            ->get();

        // Plain arrays, because this is read once for every shift on every day, and collections are several times slower.
        $volunteerCounts = [];
        ShiftUser::query()
            ->select('shift_date', 'shift_id')
            ->selectRaw('COUNT(*) as volunteer_count')
            ->whereBetween('shift_date', [$startDate, $endDate])
            ->groupBy('shift_date', 'shift_id')
            ->toBase()
            ->get()
            ->each(function (stdClass $count) use (&$volunteerCounts) {
                $volunteerCounts[$count->shift_date][$count->shift_id] = $count->volunteer_count;
            });

        $weekdayColumns = collect(CarbonPeriodImmutable::create($startDate, $endDate))
            ->mapWithKeys(fn (CarbonImmutable $date) => [$date->toDateString() => Shift::weekdayColumn($date)])
            ->all();

        $days = array_map(fn () => new DailyShiftCountData, $weekdayColumns);

        foreach ($shifts as $shift) {
            $shiftId = $shift->id;
            $maxVolunteers = $shift->max_volunteers;

            foreach ($shift->datesRunningOn($weekdayColumns) as $date) {
                $days[$date]->addShift($volunteerCounts[$date][$shiftId] ?? 0, $maxVolunteers);
            }
        }

        return collect($days);
    }
}
