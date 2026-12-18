<?php

namespace App\Actions;

use App\Enums\NotificationType;
use App\Models\NotificationLog;
use App\Models\ShiftUser;
use App\Models\User;
use App\Notifications\NotificationLogger;
use App\Notifications\ShiftReminderNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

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
     * Does nothing until today's send is due, then sends once. Each volunteer gets one email per shift date.
     * Volunteers who turned off Notification emails are not emailed, and not counted, but the log records them as
     * skipped. One volunteer's failed email is reported and does not stop the others. If it never reached the queue,
     * and so is not in the Notification Log, the day is not recorded as sent, so the next run tries them again.
     *
     * @param  bool  $force  Send for today's shift dates even if it isn't due yet or was already sent today. A forced
     *                       send is not recorded as today's send, so the scheduled one still goes out at its time and
     *                       reaches anyone assigned since; no one is reminded twice.
     * @return array{users_notified: int, assignments_notified: int}
     */
    public function execute(bool $force = false, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $isDue = $this->schedule->isDue($now);

        if (! $force && ! $isDue) {
            return ['users_notified' => 0, 'assignments_notified' => 0];
        }

        $shiftDates = $this->schedule->shiftDatesFor($now);
        $notifiedUserIds = [];
        $assignmentsNotified = 0;
        $hasUnloggedFailure = false;
        $startedAt = Carbon::now()->startOfSecond();

        $this->getShiftReminderAssignments->notYetReminded($shiftDates['start'], $shiftDates['end'])
            ->whereHas('user', fn ($query) => $query->enabled()->whereNotNull('email'))
            ->get()
            ->groupBy(fn (ShiftUser $assignment) => $assignment->user_id.'|'.Carbon::parse($assignment->shift_date)->toDateString())
            ->each(function (Collection $userAssignments) use (&$notifiedUserIds, &$assignmentsNotified, &$hasUnloggedFailure, $startedAt) {
                /** @var User $user */
                $user = $userAssignments->first()->user;

                $notification = new ShiftReminderNotification(
                    $userAssignments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    ['date' => Carbon::parse($userAssignments->first()->shift_date)->format('l, j F Y')],
                );

                if (! $user->receives_notification_emails) {
                    $this->notificationLogger->skipped($notification, $user, 'mail', NotificationLogger::TURNED_OFF_NOTIFICATION_EMAILS);

                    return;
                }

                try {
                    $user->notify($notification);
                } catch (Throwable $exception) {
                    report($exception);
                    // With the queue off (sync), the email failed as it was sent and the Notification Log has the
                    // failure, to resend from there. Otherwise the job never reached the queue and nothing records
                    // it, so the day is left open for the next run to try again.
                    $wasLogged = NotificationLog::query()
                        ->where('type', NotificationType::ShiftReminder->value)
                        ->whereMorphedTo('notifiable', $user)
                        ->where('created_at', '>=', $startedAt)
                        ->exists();
                    $hasUnloggedFailure = $hasUnloggedFailure || ! $wasLogged;

                    return;
                }

                $notifiedUserIds[$user->id] = true;
                $assignmentsNotified += $userAssignments->count();
            });

        if ($isDue && ! $hasUnloggedFailure) {
            $this->schedule->markSentOn($now, $shiftDates['end']);
        }

        return [
            'users_notified' => count($notifiedUserIds),
            'assignments_notified' => $assignmentsNotified,
        ];
    }
}
