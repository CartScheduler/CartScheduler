<?php

namespace App\Data;

use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The part of AvailableShiftsData sent when another date is picked. Free places cover the rest of that date's month.
 */
#[TypeScript]
class DayShiftsData extends Data
{
    public function __construct(
        #[LiteralTypeScriptType('{[date: string]: App.Data.AvailableShiftMetaData}')]
        public Collection $freeShifts,
        /** @var Collection<LocationData> */
        public Collection $locations,
        public string $maxDateReservation,
    ) {}
}
