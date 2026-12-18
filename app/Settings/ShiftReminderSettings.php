<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * When Shift Reminders are sent. Admins change these on the Shift Reminder email page.
 */
class ShiftReminderSettings extends Settings
{
    public bool $enabled;

    /** The time of day the reminders are sent, as HH:MM in the app's timezone. */
    public string $sendAt;

    /** How many days ahead of the send the shift date is: 2 means a Monday send covers Wednesday's shifts. */
    public int $daysBefore;

    /** The date (Y-m-d) of the last send, so a day is only sent once however often the scheduler checks. */
    public ?string $lastSentOn;

    /**
     * The last shift date (Y-m-d) a scheduled send has covered. When Days before is raised, the next send also covers
     * the dates between this and its own shift date, which no send would otherwise reach.
     */
    public ?string $coveredThrough;

    public static function group(): string
    {
        return 'shift_reminders';
    }
}
