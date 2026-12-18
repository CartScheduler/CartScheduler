<?php

namespace App\Models;

use App\Enums\AssignmentSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ShiftUser extends Pivot
{
    use HasFactory;

    public $timestamps = false;

    public $incrementing = true;

    protected $fillable = [
        'shift_date',
        'assigned_by',
        'assignment_source',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assignment_source' => AssignmentSource::class,
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user who made this assignment. Null for assignments made before provenance was recorded.
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function notificationLogs(): MorphToMany
    {
        return $this->morphToMany(NotificationLog::class, 'subject', 'notification_log_subjects');
    }

    /**
     * Only assignments a volunteer can actually turn up for: their shift and its location are enabled, and the shift
     * runs on the assignment date. Emails about assignments use this so none mentions a shift that does not happen.
     *
     * @param  Builder<ShiftUser>  $query
     */
    public function scopeOnShiftThatRuns(Builder $query): void
    {
        $query->whereHas('shift', fn (Builder $shifts) => self::whereShiftRunsOnAssignmentDate($shifts)
            ->where('is_enabled', true)
            ->whereHas('location', fn (Builder $locations) => $locations->where('is_enabled', true)));
    }

    /**
     * Only assignments on a date their shift runs: inside its available from/to dates, on a ticked weekday. The
     * assignment is kept when an admin changes those, so it can still fall on a date the shift no longer runs.
     *
     * The conditions read `shifts` and `shift_user` by table name, so the query must already have the `shifts` table,
     * joined or in a subquery on the shift such as `whereHas('shift', ...)`.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function whereShiftRunsOnAssignmentDate(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_from')
                ->orWhereRaw('DATE(shifts.available_from) <= shift_user.shift_date'))
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_to')
                ->orWhereRaw('DATE(shifts.available_to) >= shift_user.shift_date'))
            ->whereRaw('CASE DAYOFWEEK(shift_user.shift_date)
                            WHEN 1 THEN shifts.day_sunday
                            WHEN 2 THEN shifts.day_monday
                            WHEN 3 THEN shifts.day_tuesday
                            WHEN 4 THEN shifts.day_wednesday
                            WHEN 5 THEN shifts.day_thursday
                            WHEN 6 THEN shifts.day_friday
                            WHEN 7 THEN shifts.day_saturday
                        END = 1');
    }

    /**
     * Assignments whose date falls inside one of the volunteer's own Holidays. Holidays are whole days stored as
     * start-of-day and end-of-day times, so their DATE() is compared; shift_date is compared directly so its index
     * stays usable.
     *
     * @param  Builder<ShiftUser>  $query
     */
    public function scopeDuringOwnHoliday(Builder $query): void
    {
        $query->whereExists(fn (QueryBuilder $holidays) => $holidays
            ->selectRaw('1')
            ->from('user_vacations')
            ->whereColumn('user_vacations.user_id', 'shift_user.user_id')
            ->whereRaw('DATE(user_vacations.start_date) <= shift_user.shift_date')
            ->whereRaw('DATE(user_vacations.end_date) >= shift_user.shift_date'));
    }

    /**
     * @param  Builder<ShiftUser>  $query
     */
    public function scopeNotDuringOwnHoliday(Builder $query): void
    {
        $query->whereNot(fn (Builder $assignments) => $assignments->duringOwnHoliday());
    }
}
