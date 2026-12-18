<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the next send of a scheduled email will do: when it runs, which shift dates it covers and who gets it. For
 * Shift Assignments Released the dates are the Release Period; for a Shift Reminder, a single shift date.
 */
#[TypeScript]
class EmailSendPreviewData extends Data
{
    public function __construct(
        public string $sends_at,
        public string $sends_at_label,
        public string $period_start,
        public string $period_end,
        public string $period_label,
        public bool $enabled,
        /** @var list<EmailSendPreviewRecipientData> */
        public array $recipients = [],
        /** @var list<EmailSendPreviewRecipientData> */
        public array $disabled_volunteers = [],
        /** @var list<EmailSendPreviewRecipientData> */
        public array $on_holiday = [],
        /** @var list<EmailSendPreviewRecipientData> */
        public array $opted_out = [],
        /** @var list<EmailSendPreviewRecipientData> */
        public array $already_emailed = [],
    ) {}
}
