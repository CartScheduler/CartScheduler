<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AssignmentIssueCountsData extends Data
{
    public function __construct(
        public int $open,
        public int $next_7_days,
    ) {}
}
