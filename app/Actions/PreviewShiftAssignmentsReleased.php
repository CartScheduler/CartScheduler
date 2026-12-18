<?php

namespace App\Actions;

use App\Data\ReleasePreviewRecipientData;
use App\Data\ShiftAssignmentsReleasedPreviewData;
use App\Mail\EmailPlaceholderRegistry;
use App\Models\ShiftUser;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Previews the next Shift Assignments Released send using the same date and recipient rules as the send itself.
 */
readonly class PreviewShiftAssignmentsReleased
{
    public function __construct(
        private GetNewlyReleasedShiftDateRange $getNewlyReleasedShiftDateRange,
        private EmailPlaceholderRegistry $placeholderRegistry,
        private GetReleasePeriodAssignments $getReleasePeriodAssignments,
    ) {}

    /**
     * A disabled volunteer's shifts during their Holiday are listed as disabled, not on holiday: the disabled account
     * is the reason an admin can act on. Volunteers who turned off Notification emails are listed as opted out, unless
     * the shift is during their Holiday or their account is disabled.
     */
    public function execute(?Carbon $now = null): ShiftAssignmentsReleasedPreviewData
    {
        $sendsAt = $this->getNewlyReleasedShiftDateRange->nextReleaseAt($now);
        $range = $this->getNewlyReleasedShiftDateRange->execute(now: $sendsAt);
        $period = $this->placeholderRegistry->periodVariables($range['start'], $range['end']);
        $isEnabled = fn (ShiftUser $assignment): bool => (bool) $assignment->user->is_enabled;
        [$enabledNotOnHoliday, $disabledNotOnHoliday] = $this->getReleasePeriodAssignments
            ->notYetEmailed($range['start'], $range['end'])->get()->partition($isEnabled);
        [$toEmail, $optedOut] = $enabledNotOnHoliday->partition(
            fn (ShiftUser $assignment): bool => (bool) $assignment->user->receives_notification_emails,
        );
        [$enabledOnHoliday, $disabledOnHoliday] = $this->getReleasePeriodAssignments
            ->onHoliday($range['start'], $range['end'])->get()->partition($isEnabled);
        $recipients = $this->volunteersWithCounts($toEmail);
        $disabledVolunteers = $this->volunteersWithCounts($disabledNotOnHoliday->concat($disabledOnHoliday));
        $onHoliday = $this->volunteersWithCounts($enabledOnHoliday);
        $optedOutVolunteers = $this->volunteersWithCounts($optedOut);
        $alreadyEmailed = $this->volunteersWithCounts(
            $this->getReleasePeriodAssignments->alreadyEmailed($range['start'], $range['end'])->get(),
        );

        return new ShiftAssignmentsReleasedPreviewData(
            sends_at: $sendsAt->toIso8601String(),
            sends_at_label: $sendsAt->format('D j M Y, g:i A T'),
            period_start: $period['start'],
            period_end: $period['end'],
            period_label: $this->periodLabel($range['start'], $range['end']),
            enabled: filter_var(config('cart-scheduler.shift_assignment_notifications_enabled'), FILTER_VALIDATE_BOOLEAN),
            recipients: $recipients->all(),
            disabled_volunteers: $disabledVolunteers->all(),
            on_holiday: $onHoliday->all(),
            opted_out: $optedOutVolunteers->all(),
            already_emailed: $alreadyEmailed->all(),
        );
    }

    /**
     * One entry per volunteer, sorted by name, with how many of the given assignments are theirs.
     *
     * @param  EloquentCollection<int, ShiftUser>  $assignments
     * @return Collection<int, ReleasePreviewRecipientData>
     */
    private function volunteersWithCounts(EloquentCollection $assignments): Collection
    {
        return $assignments
            ->groupBy('user_id')
            ->map(fn (Collection $userAssignments) => new ReleasePreviewRecipientData(
                name: $userAssignments->first()->user->name,
                email: $userAssignments->first()->user->email,
                assignment_count: $userAssignments->count(),
            ))
            ->sortBy(fn (ReleasePreviewRecipientData $volunteer) => $volunteer->name)
            ->values()
            ->toBase();
    }

    private function periodLabel(Carbon $start, Carbon $end): string
    {
        $startLabel = $start->format('D j M Y');
        $endLabel = $end->format('D j M Y');

        return $startLabel === $endLabel ? $startLabel : $startLabel.' – '.$endLabel;
    }
}
