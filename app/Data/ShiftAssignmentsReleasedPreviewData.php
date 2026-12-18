<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the next Shift Assignments Released send will do: when it runs, which Release Period it covers and who gets it.
 */
#[TypeScript]
class ShiftAssignmentsReleasedPreviewData extends Data
{
    public function __construct(
        public string $sends_at,
        public string $sends_at_label,
        public string $period_start,
        public string $period_end,
        public string $period_label,
        public bool $enabled,
        /** @var list<ReleasePreviewRecipientData> */
        public array $recipients = [],
        /** @var list<ReleasePreviewRecipientData> */
        public array $disabled_volunteers = [],
        /** @var list<ReleasePreviewRecipientData> */
        public array $on_holiday = [],
        /** @var list<ReleasePreviewRecipientData> */
        public array $opted_out = [],
        /** @var list<ReleasePreviewRecipientData> */
        public array $already_emailed = [],
    ) {}
}
