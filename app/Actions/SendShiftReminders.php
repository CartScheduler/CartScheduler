<?php

namespace App\Actions;

use App\Models\User;
use App\Notifications\NotificationLogger;
use App\Notifications\ShiftReminderNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sends today's Shift Reminders: one email per volunteer, listing their Assignments on the shift date the
 * settings point at.
 */
readonly class SendShiftReminders
{
    public function __construct(
        private ShiftReminderSchedule $schedule,
        private GetShiftReminderAssignments $getShiftReminderAssignments,
        private NotificationLogger $notificationLogger,
    ) {}

    /**
     * Does nothing until today's send is due, then sends once. Volunteers who turned off Notification emails are
     * not emailed, and not counted, but the log records them as skipped.
     *
     * @param  bool  $force  Send for today's shift date even if it isn't due yet or was already sent today.
     * @return array{users_notified: int, assignments_notified: int}
     */
    public function execute(bool $force = false, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        if (! $force && ! $this->schedule->isDue($now)) {
            return ['users_notified' => 0, 'assignments_notified' => 0];
        }

        $shiftDate = $this->schedule->shiftDateFor($now);
        $reminder = ['date' => $shiftDate->format('l, j F Y')];
        $usersNotified = 0;
        $assignmentsNotified = 0;

        $this->getShiftReminderAssignments->notYetReminded($shiftDate)
            ->whereHas('user', fn ($query) => $query->enabled()->whereNotNull('email'))
            ->get()
            ->groupBy('user_id')
            ->each(function (Collection $userAssignments) use ($reminder, &$usersNotified, &$assignmentsNotified) {
                /** @var User $user */
                $user = $userAssignments->first()->user;

                $notification = new ShiftReminderNotification(
                    $userAssignments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    $reminder,
                );

                if (! $user->receives_notification_emails) {
                    $this->notificationLogger->skipped($notification, $user, 'mail', NotificationLogger::TURNED_OFF_NOTIFICATION_EMAILS);

                    return;
                }

                $user->notify($notification);

                $usersNotified++;
                $assignmentsNotified += $userAssignments->count();
            });

        $this->schedule->markSentOn($now);

        return [
            'users_notified' => $usersNotified,
            'assignments_notified' => $assignmentsNotified,
        ];
    }
}
