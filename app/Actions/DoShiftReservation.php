<?php

namespace App\Actions;

use App\Enums\AssignmentSource;
use App\Events\AssignmentMade;
use App\Exceptions\ShiftAvailabilityException;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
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

        AssignmentMade::dispatch($shift->id, $userId, $shiftDate->toDateString(), $location->name, $assignedBy->id, $source, CarbonImmutable::now());
    }
}
