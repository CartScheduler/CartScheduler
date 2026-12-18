<?php

namespace App\Actions;

use App\Data\AssignmentIssueCountsData;
use App\Models\ShiftUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Assignment issues with the Holiday reason: assignments from today onwards whose date falls inside one of the
 * volunteer's Holidays. Computed from current data, so an issue disappears as soon as it is resolved.
 */
class GetHolidayAssignmentIssues
{
    /**
     * @return Collection<int, ShiftUser>
     */
    public function execute(): Collection
    {
        return $this->query()
            ->with([
                'user',
                'assignedBy:id,name',
                'shift.location',
                'user.vacations' => fn ($query) => $query->orderBy('start_date'),
            ])
            ->orderBy('shift_user.shift_date')
            ->orderBy('shifts.start_time')
            ->orderBy('users.name')
            ->get();
    }

    public function count(): int
    {
        return $this->query()->count();
    }

    /**
     * The open count and the count within the next $days days, in one query. The window includes today, so 7 days
     * means today and the 6 days after it. Never cache this: an issue must leave the counts as soon as it is resolved.
     */
    public function counts(int $days = 7): AssignmentIssueCountsData
    {
        $row = $this->query()
            ->toBase()
            ->select([])
            ->selectRaw('COUNT(*) AS open')
            ->selectRaw('COUNT(CASE WHEN shift_user.shift_date <= ? THEN 1 END) AS within_days', [today()->addDays($days - 1)->toDateString()])
            ->first();

        return new AssignmentIssueCountsData(
            open: (int) $row->open,
            next_7_days: (int) $row->within_days,
        );
    }

    /**
     * The names of everyone on each issue's shift, apart from the issue's own volunteer, fetched in one query.
     *
     * @param  Collection<int, ShiftUser>  $issues
     * @return array<int, string[]> keyed by the issue's shift_user id
     */
    public function otherVolunteersFor(Collection $issues): array
    {
        if ($issues->isEmpty()) {
            return [];
        }

        $shiftKey = static fn (ShiftUser $assignment): string => $assignment->shift_id.'|'.Carbon::parse($assignment->shift_date)->toDateString();

        $assignmentsByShift = ShiftUser::query()
            ->with('user:id,name')
            ->where(fn (Builder $query) => $issues
                ->unique($shiftKey)
                ->each(fn (ShiftUser $issue) => $query->orWhere(fn (Builder $query) => $query
                    ->where('shift_id', $issue->shift_id)
                    ->where('shift_date', Carbon::parse($issue->shift_date)->toDateString()))))
            ->get()
            ->groupBy($shiftKey);

        return $issues
            ->mapWithKeys(fn (ShiftUser $issue) => [
                $issue->id => $assignmentsByShift->get($shiftKey($issue), collect())
                    ->reject(fn (ShiftUser $assignment) => $assignment->user_id === $issue->user_id)
                    ->map(fn (ShiftUser $assignment) => $assignment->user->name)
                    ->sort()
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * shift_date is a DATE column with its own index, so it is compared directly to keep the index usable. The Holiday
     * match itself lives in ShiftUser::scopeDuringOwnHoliday(), shared with the Shift Assignments Released email.
     *
     * @return Builder<ShiftUser>
     */
    public function query(): Builder
    {
        return ShiftUser::query()
            ->select('shift_user.*')
            ->join('shifts', 'shifts.id', '=', 'shift_user.shift_id')
            ->join('locations', 'locations.id', '=', 'shifts.location_id')
            ->join('users', 'users.id', '=', 'shift_user.user_id')
            ->where('shifts.is_enabled', true)
            ->where('locations.is_enabled', true)
            ->where('users.is_enabled', true)
            ->where('shift_user.shift_date', '>=', today()->toDateString())
            ->where(fn (Builder $query) => ShiftUser::whereShiftRunsOnAssignmentDate($query))
            ->duringOwnHoliday();
    }
}
