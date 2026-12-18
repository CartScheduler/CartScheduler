<?php

namespace App\Notifications\Concerns;

use App\Enums\NotificationStatus;
use App\Models\User;
use App\Notifications\NotificationLogger;

/**
 * For Notification emails, which volunteers can turn off. System emails must not use this.
 */
trait SkipsWhenNotificationEmailsAreOff
{
    /**
     * Whether the volunteer has turned off Notification emails, for example while this one waited in the queue.
     * The skip is logged.
     */
    protected function notificationEmailsAreOff(object $notifiable, string $channel): bool
    {
        if (! $notifiable instanceof User || $notifiable->receives_notification_emails) {
            return false;
        }

        app(NotificationLogger::class)->finish($this, $channel, NotificationStatus::Skipped,
            NotificationLogger::TURNED_OFF_NOTIFICATION_EMAILS);

        return true;
    }
}
