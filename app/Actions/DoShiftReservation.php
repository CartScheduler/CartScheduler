<?php

namespace App\Actions;

use App\Enums\AssignmentSource;
use App\Events\AssignmentMade;
use App\Exceptions\ShiftAvailabilityException;
use App\Models\Location;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DoShiftReservation
{
    public function __construct(private readonly ValidateShiftIsNotFullAction $validateShiftIsNotFullAction) {}

    /**
     * The volunteer is normally checked before this. If that check is missed, the database refuses the duplicate and
     * the caller gets the same validation error.
     *
     * @throws ShiftAvailabilityException
     * @throws ValidationException
     */
    public function execute(Shift $shift, Location $location, int $userId, Carbon|\Carbon\Carbon $shiftDate, User $assignedBy, AssignmentSource $source): void
    {
        $this->validateShiftIsNotFullAction->execute($shift, $shiftDate);

        try {
            $shift->attachUserOnDate($userId, $shiftDate, $assignedBy, $source);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['shift' => __('validation.unique', ['attribute' => 'shift'])]);
        }

        AssignmentMade::dispatch($shift->id, $userId, $shiftDate->toDateString(), $location->name, $assignedBy->id, $source, CarbonImmutable::now());
    }
}
