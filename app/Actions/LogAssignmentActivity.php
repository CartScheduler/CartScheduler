<?php

namespace App\Actions;

use App\Events\AssignmentChanged;
use App\Models\Shift;
use App\Models\User;

/**
 * Writes one assignment change to the activity log, dated when the change happened rather than when it is written.
 */
class LogAssignmentActivity
{
    public function execute(AssignmentChanged $change): void
    {
        $logger = activity()
            ->causedBy($change->changedById ? User::find($change->changedById) : null)
            ->createdAt($change->changedAt)
            ->withProperties([
                $change->isAssigned() ? 'user_id' : 'user' => $change->volunteerId,
                'shift_date' => $change->shiftDate,
                'shift.location.name' => $change->locationName,
                'assignment_source' => $change->source->value,
            ]);

        $shift = Shift::find($change->shiftId);
        if ($shift) {
            $logger->performedOn($shift);
        }

        $logger->log($change->isAssigned() ? 'shift_reserved' : 'shift_unreserved');
    }
}
