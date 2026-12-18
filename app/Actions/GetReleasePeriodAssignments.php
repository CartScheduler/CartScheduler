<?php

namespace App\Actions;

use App\Enums\NotificationStatus;
use App\Enums\NotificationType;
use App\Models\ShiftUser;
use App\Notifications\NotificationLogger;
use App\Settings\GeneralSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Assignments in a Release Period, split by whether they have had a Shift Assignments Released email.
 *
 * Shared by the send and the email page preview so both always agree on who is covered.
 */
readonly class GetReleasePeriodAssignments
{
    public function __construct(private GeneralSettings $settings) {}

    /**
     * Assignments not yet emailed: the ones the next send will cover. An Assignment skipped because its volunteer
     * had turned off Notification emails counts as dealt with, so it is not skipped again on every later run, and is
     * not emailed if they turn them back on.
     *
     * @return Builder<ShiftUser>
     */
    public function notYetEmailed(Carbon $start, Carbon $end): Builder
    {
        return $this->inPeriod($start, $end)
            ->whereDoesntHave('notificationLogs', $this->releasedEmailDealtWith(...))
            ->when($this->holidaysApply(), fn (Builder $query) => $query->notDuringOwnHoliday());
    }

    /**
     * Assignments not yet emailed but during the volunteer's own Holiday, which the next send holds back.
     * Empty while volunteer availability is switched off.
     *
     * @return Builder<ShiftUser>
     */
    public function onHoliday(Carbon $start, Carbon $end): Builder
    {
        return $this->inPeriod($start, $end)
            ->whereDoesntHave('notificationLogs', $this->releasedEmailDealtWith(...))
            ->when(
                $this->holidaysApply(),
                fn (Builder $query) => $query->duringOwnHoliday(),
                fn (Builder $query) => $query->whereRaw('1 = 0'),
            );
    }

    /**
     * Assignments already emailed, which the next send will skip.
     *
     * @return Builder<ShiftUser>
     */
    public function alreadyEmailed(Carbon $start, Carbon $end): Builder
    {
        return $this->inPeriod($start, $end)
            ->whereHas('notificationLogs', $this->activeReleasedEmail(...));
    }

    /**
     * @return Builder<ShiftUser>
     */
    private function inPeriod(Carbon $start, Carbon $end): Builder
    {
        return ShiftUser::query()
            ->with('user')
            ->whereDate('shift_date', '>=', $start->toDateString())
            ->whereDate('shift_date', '<=', $end->toDateString())
            ->orderBy('shift_date');
    }

    /**
     * Holidays only exist for volunteers while availability is switched on, so only then do they hold a shift back.
     */
    private function holidaysApply(): bool
    {
        return $this->settings->enableUserAvailability;
    }

    private function activeReleasedEmail(Builder $query): void
    {
        $query->where('type', NotificationType::ShiftAssignmentsReleased->value)
            ->whereIn('status', NotificationStatus::active());
    }

    /**
     * Emailed (or on its way), or skipped because the volunteer had turned off Notification emails.
     */
    private function releasedEmailDealtWith(Builder $query): void
    {
        $query->where('type', NotificationType::ShiftAssignmentsReleased->value)
            ->where(fn (Builder $query) => $query
                ->whereIn('status', NotificationStatus::active())
                ->orWhere(fn (Builder $query) => $query
                    ->where('status', NotificationStatus::Skipped)
                    ->where('error', NotificationLogger::TURNED_OFF_NOTIFICATION_EMAILS)));
    }
}
