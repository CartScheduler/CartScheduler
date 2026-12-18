<?php

namespace App\Actions;

use App\Enums\NotificationStatus;
use App\Enums\NotificationType;
use App\Models\ShiftUser;
use App\Settings\GeneralSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Assignments on one shift date, split by whether they have had a Shift Reminder.
 *
 * Shared by the send and the email page preview so both always agree on who is covered.
 */
readonly class GetShiftReminderAssignments
{
    public function __construct(private GeneralSettings $settings) {}

    /**
     * Assignments not yet reminded: the ones the next send will cover. An Assignment skipped because its volunteer
     * had turned off Notification emails counts as covered, as it does for the release email.
     *
     * @return Builder<ShiftUser>
     */
    public function notYetReminded(Carbon $start, Carbon $end): Builder
    {
        return $this->onDates($start, $end)
            ->whereDoesntHave('notificationLogs', fn (Builder $logs) => $logs->coversAssignments(NotificationType::ShiftReminder))
            ->when($this->holidaysApply(), fn (Builder $query) => $query->notDuringOwnHoliday());
    }

    /**
     * Assignments not yet reminded but during the volunteer's own Holiday, which the next send holds back.
     * Empty while volunteer availability is switched off.
     *
     * @return Builder<ShiftUser>
     */
    public function onHoliday(Carbon $start, Carbon $end): Builder
    {
        return $this->onDates($start, $end)
            ->whereDoesntHave('notificationLogs', fn (Builder $logs) => $logs->coversAssignments(NotificationType::ShiftReminder))
            ->when(
                $this->holidaysApply(),
                fn (Builder $query) => $query->duringOwnHoliday(),
                fn (Builder $query) => $query->whereRaw('1 = 0'),
            );
    }

    /**
     * Assignments already reminded, which the next send skips so each Assignment gets one reminder.
     *
     * @return Builder<ShiftUser>
     */
    public function alreadyReminded(Carbon $start, Carbon $end): Builder
    {
        return $this->onDates($start, $end)
            ->whereHas('notificationLogs', $this->activeReminder(...));
    }

    /**
     * Assignments on the given shift dates, on enabled shifts at enabled locations, on dates the shift still runs: no
     * one is reminded to turn up for a shift that has been switched off, or no longer runs that day.
     *
     * @return Builder<ShiftUser>
     */
    private function onDates(Carbon $start, Carbon $end): Builder
    {
        return ShiftUser::query()
            ->with('user')
            ->whereDate('shift_date', '>=', $start->toDateString())
            ->whereDate('shift_date', '<=', $end->toDateString())
            ->whereHas('shift', fn (Builder $shifts) => ShiftUser::whereShiftRunsOnAssignmentDate($shifts)
                ->where('is_enabled', true)
                ->whereHas('location', fn (Builder $locations) => $locations->where('is_enabled', true)))
            ->orderBy('shift_date');
    }

    /**
     * Holidays only exist for volunteers while availability is switched on, so only then do they hold a shift back.
     */
    private function holidaysApply(): bool
    {
        return $this->settings->enableUserAvailability;
    }

    private function activeReminder(Builder $query): void
    {
        $query->where('type', NotificationType::ShiftReminder->value)
            ->whereIn('status', NotificationStatus::active());
    }
}
