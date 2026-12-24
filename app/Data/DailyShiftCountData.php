<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class DailyShiftCountData extends Data
{
    public function __construct(
        public int $volunteers = 0,
        public int $places = 0,
        public int $free_places = 0,
    ) {}

    public function addShift(int $volunteers, int $maxVolunteers): void
    {
        $this->volunteers += $volunteers;
        $this->places += $maxVolunteers;
        // Per shift, so that a shift with too many volunteers does not hide a free place on another one.
        $this->free_places += max(0, $maxVolunteers - $volunteers);
    }
}
