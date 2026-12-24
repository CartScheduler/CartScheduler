<?php

namespace App\Actions;

use App\Data\DailyShiftCountData;
use App\Models\Shift;
use App\Models\ShiftUser;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Support\Collection;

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

        $volunteerCounts = ShiftUser::query()
            ->select('shift_date', 'shift_id')
            ->selectRaw('COUNT(*) as volunteer_count')
            ->whereBetween('shift_date', [$startDate, $endDate])
            ->groupBy('shift_date', 'shift_id')
            ->toBase()
            ->get()
            ->groupBy('shift_date')
            ->map(fn (Collection $counts) => $counts->pluck('volunteer_count', 'shift_id'));

        $weekdayColumns = collect(CarbonPeriodImmutable::create($startDate, $endDate))
            ->mapWithKeys(fn (CarbonImmutable $date) => [$date->toDateString() => Shift::weekdayColumn($date)]);

        $days = $weekdayColumns->map(fn () => new DailyShiftCountData);

        foreach ($shifts as $shift) {
            foreach ($shift->datesRunningOn($weekdayColumns->all()) as $date) {
                $days[$date]->addShift($volunteerCounts->get($date)?->get($shift->id) ?? 0, $shift->max_volunteers);
            }
        }

        return $days;
    }
}
