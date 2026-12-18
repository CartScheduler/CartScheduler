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
     * The shift dates a send on the given day reminds volunteers about: the date Days before points at, and, when
     * Days before was raised since yesterday's send, the dates between the last one covered and that date, which no
     * send would otherwise reach. Only a send that follows yesterday's fills that gap: after reminders were off, or a
     * day was missed, a send covers just its own date, so a missed day's reminders stay dropped.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function shiftDatesFor(Carbon $sendDay): array
    {
        $sendDay = $sendDay->copy()->startOfDay();
        $end = $sendDay->copy()->addDays($this->settings->daysBefore);
        $sentYesterday = $this->settings->lastSentOn === $sendDay->copy()->subDay()->toDateString();
        $coveredThrough = $this->settings->coveredThrough ? Carbon::parse($this->settings->coveredThrough)->startOfDay() : null;

        $start = $sentYesterday && $coveredThrough && $coveredThrough->gte($sendDay) && $coveredThrough->lt($end)
            ? $coveredThrough->copy()->addDay()
            : $end->copy();

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Records a scheduled send. Only the send's own state is written, from freshly loaded settings, so a change an
     * admin saves while the send is running is not overwritten with the values the send started with.
     */
    public function markSentOn(Carbon $day, Carbon $coveredThrough): void
    {
        $this->settings->refresh();
        $this->settings->lastSentOn = $day->toDateString();
        // This send's own last date, even when an earlier send reached further: after Days before is lowered then
        // raised, the gap starts from what the recent sends covered. Anyone already reminded is not reminded again.
        $this->settings->coveredThrough = $coveredThrough->toDateString();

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
