<?php

namespace App\Actions;

use App\Data\AvailableShiftMetaData;
use App\Data\DailyShiftCountData;
use Illuminate\Support\Collection;

class GetAvailableShiftsCount
{
    public function __construct(private readonly GetDailyShiftCounts $getDailyShiftCounts) {}

    /**
     * Returns 3 properties for each date in the range: volunteer_count, max_allowed, has_availability
     * - volunteer_count: the number of volunteers already signed up for a shift on that date
     * - max_allowed: the maximum number of volunteers allowed on that date, for all shifts together
     * - has_availability: whether at least one shift on that date still has a free place
     *
     * Parameters line up with those in cart-scheduler config
     *
     * @param  string  $startDate  YYYY-MM-DD
     * @param  string  $endDate  YYYY-MM-DD
     * @return Collection<string, AvailableShiftMetaData> Keyed by date
     */
    public function execute(string $startDate, string $endDate): Collection
    {
        return $this->getDailyShiftCounts->execute($startDate, $endDate)
            ->map(fn (DailyShiftCountData $day) => new AvailableShiftMetaData(
                volunteer_count: $day->volunteers,
                max_allowed: $day->places,
                has_availability: $day->free_places > 0,
            ));
    }
}
