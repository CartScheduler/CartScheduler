<?php

namespace App\Actions;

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

    public function countWithinDays(int $days): int
    {
        return $this->query()
            ->whereDate('shift_user.shift_date', '<=', Carbon::today()->addDays($days)->toDateString())
            ->count();
    }

    /**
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
            ->whereDate('shift_user.shift_date', '>=', Carbon::today()->toDateString())
            ->whereExists(fn (QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('user_vacations')
                ->whereColumn('user_vacations.user_id', 'shift_user.user_id')
                // Holidays are whole days: compare dates, not the stored start-of-day/end-of-day times.
                ->whereRaw('DATE(user_vacations.start_date) <= shift_user.shift_date')
                ->whereRaw('DATE(user_vacations.end_date) >= shift_user.shift_date'));
    }
}
