<?php

namespace App\Actions;

use App\Mail\EmailPlaceholderRegistry;
use App\Models\User;
use App\Notifications\NotificationLogger;
use App\Notifications\ShiftAssignmentsReleasedNotification;
use Illuminate\Support\Collection;

readonly class NotifyVolunteersOfReleasedShifts
{
    public function __construct(
        private GetNewlyReleasedShiftDateRange $getNewlyReleasedShiftDateRange,
        private EmailPlaceholderRegistry $placeholderRegistry,
        private GetReleasePeriodAssignments $getReleasePeriodAssignments,
        private NotificationLogger $notificationLogger,
    ) {}

    /**
     * Volunteers who turned off Notification emails are not emailed, and not counted, but the log records them as
     * skipped.
     *
     * @return array{users_notified: int, assignments_notified: int}
     */
    public function execute(bool $force = false): array
    {
        $range = $this->getNewlyReleasedShiftDateRange->execute($force);

        if ($range === null) {
            return ['users_notified' => 0, 'assignments_notified' => 0];
        }

        $assignments = $this->getReleasePeriodAssignments->notYetEmailed($range['start'], $range['end'])
            ->whereHas('user', fn ($query) => $query->enabled()->whereNotNull('email'))
            ->get();

        if ($assignments->isEmpty()) {
            return ['users_notified' => 0, 'assignments_notified' => 0];
        }

        $period = $this->placeholderRegistry->periodVariables($range['start'], $range['end']);
        $usersNotified = 0;
        $assignmentsNotified = 0;

        $assignments->groupBy('user_id')->each(function (Collection $userAssignments) use ($period, &$usersNotified, &$assignmentsNotified) {
            /** @var User $user */
            $user = $userAssignments->first()->user;

            $notification = new ShiftAssignmentsReleasedNotification(
                $userAssignments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                $period,
            );

            if (! $user->receives_notification_emails) {
                $this->notificationLogger->skipped($notification, $user, 'mail', NotificationLogger::TURNED_OFF_NOTIFICATION_EMAILS);

                return;
            }

            $user->notify($notification);

            $usersNotified++;
            $assignmentsNotified += $userAssignments->count();
        });

        return [
            'users_notified' => $usersNotified,
            'assignments_notified' => $assignmentsNotified,
        ];
    }
}
