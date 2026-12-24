<?php

namespace App\Actions;

use App\Data\DailyShiftCountData;
use App\Data\FilledShiftData;
use Illuminate\Support\Carbon;

class GetShiftFilledData
{
    public function __construct(private readonly GetDailyShiftCounts $getDailyShiftCounts) {}

    /**
     * @return array<int, FilledShiftData>
     */
    public function execute(?string $duration = null): array
    {
        $start = Carbon::today();
        $startDate = $start->format('Y-m-d');
        $endDate = (match ($duration) {
            'fortnight' => $start->addWeeks(2)->subDay(),
            default => $start->addMonth()->subDay(),
        })->format('Y-m-d');

        return $this->getDailyShiftCounts->execute($startDate, $endDate)
            ->map(fn (DailyShiftCountData $day, string $date) => new FilledShiftData(
                date: $date,
                shifts_filled: $day->volunteers,
                shifts_available: $day->places,
            ))
            ->values()
            ->all();
    }
}
