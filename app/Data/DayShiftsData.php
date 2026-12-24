<?php

namespace App\Data;

use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The part of AvailableShiftsData that changes when another date is picked.
 */
#[TypeScript]
class DayShiftsData extends Data
{
    public function __construct(
        /** @var Collection<LocationData> */
        public Collection $locations,
        public string $maxDateReservation,
    ) {}
}
