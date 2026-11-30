<?php

namespace App\Models;

use App\Enums\AssignmentSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ShiftUser extends Pivot
{
    use HasFactory;
    use LogsActivity;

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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll();
    }
}
