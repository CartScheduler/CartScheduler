<?php

namespace App\Events;

/**
 * A volunteer was taken off a shift, by removing themselves, by an admin, or by an admin moving them to another shift.
 */
class AssignmentRemoved extends AssignmentChanged
{
    public function isAssigned(): bool
    {
        return false;
    }
}
