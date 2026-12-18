<?php

namespace App\Actions;

use App\Data\AssignmentIssueCountsData;
use App\Models\ShiftUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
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
     * Only shifts that run on the assignment's date: the dashboard (GetLocationsForShifts) shows no others, so an
     * issue on one could not be cleared from there. The shift's weekday must be ticked and the date must fall within
     * its available_from and available_to, which are stored as start-of-day and end-of-day times.
     *
     * @param  Builder<ShiftUser>  $query
     * @return Builder<ShiftUser>
     */
    private function whereShiftRunsOnAssignmentDate(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_from')
                ->orWhereRaw('DATE(shifts.available_from) <= shift_user.shift_date'))
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_to')
                ->orWhereRaw('DATE(shifts.available_to) >= shift_user.shift_date'))
            ->whereRaw('CASE DAYOFWEEK(shift_user.shift_date)
                            WHEN 1 THEN shifts.day_sunday
                            WHEN 2 THEN shifts.day_monday
                            WHEN 3 THEN shifts.day_tuesday
                            WHEN 4 THEN shifts.day_wednesday
                            WHEN 5 THEN shifts.day_thursday
                            WHEN 6 THEN shifts.day_friday
                            WHEN 7 THEN shifts.day_saturday
                        END = 1');
    }

    /**
     * shift_date is a DATE column with its own index, so it is compared directly to keep the index usable. Holidays
     * are whole days stored as start-of-day and end-of-day times, so their DATE() is compared, not the times.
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
            ->where(fn (Builder $query) => $this->whereShiftRunsOnAssignmentDate($query))
            ->whereExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('user_vacations')
                ->whereColumn('user_vacations.user_id', 'shift_user.user_id')
                ->whereRaw('DATE(user_vacations.start_date) <= shift_user.shift_date')
                ->whereRaw('DATE(user_vacations.end_date) >= shift_user.shift_date'));
    }
}
