<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AvailableShiftMetaData extends Data
{
    public function __construct(
        public int $volunteer_count,
        public int $max_allowed,
        public bool $has_availability,
    ) {}
}
