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
     * Assignments not yet reminded: the ones the next send will cover.
     *
     * @return Builder<ShiftUser>
     */
    public function notYetReminded(Carbon $shiftDate): Builder
    {
        return $this->onDate($shiftDate)
            ->whereDoesntHave('notificationLogs', $this->activeReminder(...))
            ->when($this->holidaysApply(), fn (Builder $query) => $query->notDuringOwnHoliday());
    }

    /**
     * Assignments not yet reminded but during the volunteer's own Holiday, which the next send holds back.
     * Empty while volunteer availability is switched off.
     *
     * @return Builder<ShiftUser>
     */
    public function onHoliday(Carbon $shiftDate): Builder
    {
        return $this->onDate($shiftDate)
            ->whereDoesntHave('notificationLogs', $this->activeReminder(...))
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
    public function alreadyReminded(Carbon $shiftDate): Builder
    {
        return $this->onDate($shiftDate)
            ->whereHas('notificationLogs', $this->activeReminder(...));
    }

    /**
     * @return Builder<ShiftUser>
     */
    private function onDate(Carbon $shiftDate): Builder
    {
        return ShiftUser::query()
            ->with('user')
            ->whereDate('shift_date', $shiftDate->toDateString());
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
