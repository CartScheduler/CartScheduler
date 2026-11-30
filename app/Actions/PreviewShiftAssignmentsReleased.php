<?php

namespace App\Actions;

use App\Data\ReleasePreviewRecipientData;
use App\Data\ShiftAssignmentsReleasedPreviewData;
use App\Mail\EmailPlaceholderRegistry;
use App\Models\ShiftUser;
use App\Models\User;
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

    public function execute(?Carbon $now = null): ShiftAssignmentsReleasedPreviewData
    {
        $sendsAt = $this->getNewlyReleasedShiftDateRange->nextReleaseAt($now);
        $range = $this->getNewlyReleasedShiftDateRange->execute(now: $sendsAt);
        $period = $this->placeholderRegistry->periodVariables($range['start'], $range['end']);
        [$recipients, $disabledVolunteers] = $this->volunteersWithCounts(
            $this->getReleasePeriodAssignments->notYetEmailed($range['start'], $range['end'])->get(),
        )->partition(fn (array $entry) => $entry['user']->is_enabled);
        $onHoliday = $this->volunteersWithCounts(
            $this->getReleasePeriodAssignments->onHoliday($range['start'], $range['end'])->get(),
        );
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
            recipients: $recipients->pluck('data')->values()->all(),
            disabled_volunteers: $disabledVolunteers->pluck('data')->values()->all(),
            on_holiday: $onHoliday->pluck('data')->values()->all(),
            already_emailed: $alreadyEmailed->pluck('data')->values()->all(),
        );
    }

    /**
     * One entry per volunteer, sorted by name, with how many of the given assignments are theirs.
     *
     * @param  EloquentCollection<int, ShiftUser>  $assignments
     * @return Collection<int, array{user: User, data: ReleasePreviewRecipientData}>
     */
    private function volunteersWithCounts(EloquentCollection $assignments): Collection
    {
        return $assignments
            ->groupBy('user_id')
            ->map(fn (Collection $userAssignments) => [
                'user' => $userAssignments->first()->user,
                'data' => new ReleasePreviewRecipientData(
                    name: $userAssignments->first()->user->name,
                    email: $userAssignments->first()->user->email,
                    assignment_count: $userAssignments->count(),
                ),
            ])
            ->sortBy(fn (array $entry) => $entry['data']->name)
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
