<?php

namespace App\Actions;

use App\Settings\ShiftReminderSettings;
use Illuminate\Support\Carbon;

/**
 * When Shift Reminders go out, and which shift date each send covers. Shared by the send and the email page preview.
 *
 * A send that the scheduler missed at its time still goes out later the same day; after midnight it is dropped.
 */
readonly class ShiftReminderSchedule
{
    public function __construct(private ShiftReminderSettings $settings) {}

    public function isEnabled(): bool
    {
        return $this->settings->enabled;
    }

    /**
     * Whether today's reminders should be sent now: switched on, at or past today's send time, and not yet sent today.
     */
    public function isDue(?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return $this->settings->enabled
            && ! $this->hasSentOn($now)
            && $now->gte($this->sendTimeOn($now));
    }

    /**
     * The next time the reminders go out. A send that is due but has not run yet goes out at the next scheduler run.
     */
    public function nextSendAt(?Carbon $now = null): Carbon
    {
        $now ??= Carbon::now();

        if ($this->hasSentOn($now)) {
            return $this->sendTimeOn($now->copy()->addDay());
        }

        if ($now->lt($this->sendTimeOn($now))) {
            return $this->sendTimeOn($now);
        }

        return $this->settings->enabled
            ? $now->copy()->startOfMinute()->addMinute()
            : $this->sendTimeOn($now->copy()->addDay());
    }

    /**
     * The date of the shifts that a send on the given day reminds volunteers about.
     */
    public function shiftDateFor(Carbon $sendDay): Carbon
    {
        return $sendDay->copy()->startOfDay()->addDays($this->settings->daysBefore);
    }

    public function markSentOn(Carbon $day): void
    {
        $this->settings->lastSentOn = $day->toDateString();
        $this->settings->save();
    }

    private function hasSentOn(Carbon $day): bool
    {
        return $this->settings->lastSentOn === $day->toDateString();
    }

    private function sendTimeOn(Carbon $day): Carbon
    {
        return $day->copy()->setTimeFromTimeString($this->settings->sendAt);
    }
}
