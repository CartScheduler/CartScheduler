<?php

namespace App\Console\Commands;

use App\Actions\SendShiftReminders;
use App\Actions\ShiftReminderSchedule;
use Illuminate\Console\Command;

class SendShiftRemindersCommand extends Command
{
    protected $signature = 'cart-scheduler:send-shift-reminders
                            {--force : Send for today\'s shift date even if it is not yet time or was already sent today}';

    protected $description = 'Email volunteers a reminder of their shifts, at the time and days ahead set on the Shift Reminder email page.';

    public function handle(SendShiftReminders $sendShiftReminders, ShiftReminderSchedule $schedule): int
    {
        if (! $schedule->isEnabled()) {
            $this->info('Shift reminders are turned off. Turn them on from the Shift Reminder email page.');

            return self::SUCCESS;
        }

        $result = $sendShiftReminders->execute($this->option('force'));

        if ($result['users_notified'] === 0) {
            $this->info('No shift reminders to send.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Queued shift reminders for %d volunteer(s) covering %d assignment(s).',
            $result['users_notified'],
            $result['assignments_notified'],
        ));

        return self::SUCCESS;
    }
}
