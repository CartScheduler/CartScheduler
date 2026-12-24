<?php

namespace App\Actions;

use App\Data\UserShiftData;
use App\Models\ShiftUser;
use App\Models\User;
use Illuminate\Support\Collection;
use stdClass;

class GetUserShiftsData
{
    /**
     * The volunteer's own shifts in the date range, leaving out any that do not run.
     *
     * Parameters line up with those in cart-scheduler config
     *
     * @param  string  $startDate  YYYY-MM-DD
     * @param  string  $endDate  YYYY-MM-DD
     * @return Collection<string, Collection<int, Collection<UserShiftData>>>
     */
    public function execute(string $startDate, string $endDate, User $user): Collection
    {
        return ShiftUser::query()
            ->select([
                'shift_user.shift_date',
                'shift_user.user_id as volunteer_id',
                'shifts.id as shift_id',
                'shifts.start_time',
                'shifts.end_time',
                'shifts.location_id',
                'shifts.available_from',
                'shifts.available_to',
                'locations.max_volunteers',
                'locations.name as location_name',
            ])
            ->join('shifts', 'shifts.id', '=', 'shift_user.shift_id')
            ->join('locations', 'locations.id', '=', 'shifts.location_id')
            ->where('shift_user.user_id', $user->id)
            ->whereBetween('shift_user.shift_date', [$startDate, $endDate])
            ->where('shifts.is_enabled', true)
            ->where('locations.is_enabled', true)
            ->tap(ShiftUser::whereShiftRunsOnAssignmentDate(...))
            ->orderBy('shift_user.shift_date')
            ->orderBy('locations.name')
            ->orderBy('shifts.start_time')
            ->toBase()
            ->get()
            ->map(fn (stdClass $shift) => UserShiftData::from($shift))
            // Group first by shift date and then by shift id: [[shift_date => [shift_id => UserShiftData]]]
            ->groupBy([
                fn (UserShiftData $shift) => $shift->shift_date->format('Y-m-d'),
                fn (UserShiftData $shift) => $shift->shift_id,
            ]);
    }
}
