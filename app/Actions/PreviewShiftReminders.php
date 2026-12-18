<?php

namespace App\Actions;

use App\Data\EmailSendPreviewData;
use App\Data\EmailSendPreviewRecipientData;
use App\Models\ShiftUser;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Previews the next Shift Reminder send using the same schedule and recipient rules as the send itself.
 */
readonly class PreviewShiftReminders
{
    public function __construct(
        private ShiftReminderSchedule $schedule,
        private GetShiftReminderAssignments $getShiftReminderAssignments,
    ) {}

    /**
     * Who is listed where follows the release email preview: a disabled account wins over a Holiday, and a Holiday
     * over turned-off Notification emails, because that is the order an admin would act on them.
     */
    public function execute(?Carbon $now = null): EmailSendPreviewData
    {
        $sendsAt = $this->schedule->nextSendAt($now);
        $shiftDates = $this->schedule->shiftDatesFor($sendsAt);
        $isEnabled = fn (ShiftUser $assignment): bool => (bool) $assignment->user->is_enabled;
        [$enabledNotOnHoliday, $disabledNotOnHoliday] = $this->getShiftReminderAssignments
            ->notYetReminded($shiftDates['start'], $shiftDates['end'])->get()->partition($isEnabled);
        [$toEmail, $optedOut] = $enabledNotOnHoliday->partition(
            fn (ShiftUser $assignment): bool => (bool) $assignment->user->receives_notification_emails,
        );
        [$enabledOnHoliday, $disabledOnHoliday] = $this->getShiftReminderAssignments
            ->onHoliday($shiftDates['start'], $shiftDates['end'])->get()->partition($isEnabled);

        return new EmailSendPreviewData(
            sends_at: $sendsAt->toIso8601String(),
            sends_at_label: $sendsAt->format('D j M Y, g:i A T'),
            period_start: $shiftDates['start']->format('j F Y'),
            period_end: $shiftDates['end']->format('j F Y'),
            period_label: $shiftDates['start']->isSameDay($shiftDates['end'])
                ? $shiftDates['end']->format('D j M Y')
                : $shiftDates['start']->format('D j M Y').' – '.$shiftDates['end']->format('D j M Y'),
            enabled: $this->schedule->isEnabled(),
            recipients: $this->volunteersWithCounts($toEmail)->all(),
            disabled_volunteers: $this->volunteersWithCounts($disabledNotOnHoliday->concat($disabledOnHoliday))->all(),
            on_holiday: $this->volunteersWithCounts($enabledOnHoliday)->all(),
            opted_out: $this->volunteersWithCounts($optedOut)->all(),
            already_emailed: $this->volunteersWithCounts(
                $this->getShiftReminderAssignments->alreadyReminded($shiftDates['start'], $shiftDates['end'])->get(),
            )->all(),
        );
    }

    /**
     * One entry per volunteer, sorted by name, with how many of the given assignments are theirs.
     *
     * @param  EloquentCollection<int, ShiftUser>  $assignments
     * @return Collection<int, EmailSendPreviewRecipientData>
     */
    private function volunteersWithCounts(EloquentCollection $assignments): Collection
    {
        return $assignments
            ->groupBy('user_id')
            ->map(fn (Collection $userAssignments) => new EmailSendPreviewRecipientData(
                name: $userAssignments->first()->user->name,
                email: $userAssignments->first()->user->email,
                assignment_count: $userAssignments->count(),
            ))
            ->sortBy(fn (EmailSendPreviewRecipientData $volunteer) => $volunteer->name)
            ->values()
            ->toBase();
    }
}
