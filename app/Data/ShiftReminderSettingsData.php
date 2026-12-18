<?php

namespace App\Data;

use App\Settings\ShiftReminderSettings;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The Shift Reminder settings as the email page edits them.
 */
#[TypeScript]
class ShiftReminderSettingsData extends Data
{
    public function __construct(
        public bool $enabled,
        public string $send_at,
        public int $days_before,
    ) {}

    public static function fromSettings(ShiftReminderSettings $settings): self
    {
        return new self(
            enabled: $settings->enabled,
            send_at: $settings->sendAt,
            days_before: $settings->daysBefore,
        );
    }
}
