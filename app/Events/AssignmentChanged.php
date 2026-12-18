<?php

namespace App\Events;

use App\Enums\AssignmentSource;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A volunteer was put on, or taken off, a shift on one date. Carries plain values rather than models so it can
 * wait in the queue (see DebounceAssignmentActivity) and still describe the change as it was when it happened.
 */
abstract class AssignmentChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $shiftId,
        public readonly int $volunteerId,
        public readonly string $shiftDate,
        public readonly string $locationName,
        public readonly ?int $changedById,
        public readonly AssignmentSource $source,
        public readonly CarbonImmutable $changedAt,
    ) {}

    /**
     * Whether the volunteer is on the shift after this change.
     */
    abstract public function isAssigned(): bool;
}
