<?php

namespace App\Enums;

/**
 * Why a volunteer can no longer do a shift they are assigned to.
 */
enum AssignmentIssueReason: string
{
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Holiday => 'Holiday',
        };
    }
}
