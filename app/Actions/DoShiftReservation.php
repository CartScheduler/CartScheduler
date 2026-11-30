<?php

namespace App\Actions;

use App\Enums\AssignmentSource;
use App\Exceptions\ShiftAvailabilityException;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;

class DoShiftReservation
{
    public function __construct(private readonly ValidateShiftIsNotFullAction $validateShiftIsNotFullAction) {}

    /**
     * @throws ShiftAvailabilityException
     */
    public function execute(Shift $shift, Location $location, int $userId, Carbon|\Carbon\Carbon $shiftDate, User $assignedBy, AssignmentSource $source): void
    {
        $this->validateShiftIsNotFullAction->execute($shift, $shiftDate);

        $shift->attachUserOnDate($userId, $shiftDate, $assignedBy, $source);
        activity()
            ->performedOn($shift)
            ->causedBy($assignedBy)
            ->withProperties([
                'user_id' => $userId,
                'shift_date' => $shiftDate,
                'shift.location.name' => $location->name,
            ])
            ->log('shift_reserved');
    }
}
