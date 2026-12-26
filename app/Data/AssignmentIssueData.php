<?php

namespace App\Data;

use App\Enums\AssignmentIssueReason;
use App\Enums\AssignmentSource;
use App\Models\ShiftUser;
use App\Models\UserVacation;
use Illuminate\Support\Carbon;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AssignmentIssueData extends Data
{
    /**
     * @param  string[]  $other_volunteers
     */
    public function __construct(
        public int $id,
        public AssignmentIssueReason $reason,
        public string $reason_label,
        public string $shift_date,
        #[LiteralTypeScriptType('TwentyFourHourTime')]
        public string $start_time,
        #[LiteralTypeScriptType('TwentyFourHourTime')]
        public string $end_time,
        public int $shift_id,
        public string $location_name,
        public int $volunteer_id,
        public string $volunteer_name,
        public string $volunteer_email,
        public string $volunteer_phone,
        public ?string $holiday_start,
        public ?string $holiday_end,
        public ?string $holiday_description,
        public ?AssignmentSource $assignment_source,
        public ?string $assignment_source_label,
        public ?string $assigned_by_name,
        #[LiteralTypeScriptType('string[]')]
        public array $other_volunteers,
    ) {}

    /**
     * @param  string[]  $otherVolunteers
     */
    public static function fromHolidayIssue(ShiftUser $assignment, array $otherVolunteers): self
    {
        $shiftDate = Carbon::parse($assignment->shift_date)->toDateString();

        /** @var UserVacation|null $holiday */
        $holiday = $assignment->user->vacations
            ->first(fn (UserVacation $vacation) => $vacation->start_date <= $shiftDate && $vacation->end_date >= $shiftDate);

        return new self(
            id: $assignment->id,
            reason: AssignmentIssueReason::Holiday,
            reason_label: AssignmentIssueReason::Holiday->label(),
            shift_date: $shiftDate,
            start_time: $assignment->shift->start_time,
            end_time: $assignment->shift->end_time,
            shift_id: $assignment->shift_id,
            location_name: $assignment->shift->location->name,
            volunteer_id: $assignment->user->id,
            volunteer_name: $assignment->user->name,
            volunteer_email: $assignment->user->email,
            volunteer_phone: (string) $assignment->user->mobile_phone,
            holiday_start: $holiday?->start_date,
            holiday_end: $holiday?->end_date,
            holiday_description: $holiday?->description,
            assignment_source: $assignment->assignment_source,
            assignment_source_label: $assignment->assignment_source?->label(),
            assigned_by_name: $assignment->assignedBy?->name,
            other_volunteers: $otherVolunteers,
        );
    }
}
