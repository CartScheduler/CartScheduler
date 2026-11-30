<?php

namespace App\Enums;

/**
 * How a volunteer came to be on a shift. Add LinkedVolunteer together with the linked-volunteers feature.
 */
enum AssignmentSource: string
{
    case SelfBooked = 'self';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::SelfBooked => 'Self-booked',
            self::Admin => 'Admin',
        };
    }
}
