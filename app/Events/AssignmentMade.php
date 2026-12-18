<?php

namespace App\Events;

/**
 * A volunteer was put on a shift, by booking it themselves or by an admin.
 */
class AssignmentMade extends AssignmentChanged
{
    public function isAssigned(): bool
    {
        return true;
    }
}
