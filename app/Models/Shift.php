<?php

namespace App\Models;

use App\Enums\AssignmentSource;
use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @method ShiftFactory factory()
 */
class Shift extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'name',
        'location_id',
        'day_monday',
        'day_tuesday',
        'day_wednesday',
        'day_thursday',
        'day_friday',
        'day_saturday',
        'day_sunday',
        'start_time',
        'end_time',
        'available_from',
        'available_to',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'day_monday' => 'boolean',
            'day_tuesday' => 'boolean',
            'day_wednesday' => 'boolean',
            'day_thursday' => 'boolean',
            'day_friday' => 'boolean',
            'day_saturday' => 'boolean',
            'day_sunday' => 'boolean',
            'is_enabled' => 'boolean',
            'available_from' => 'datetime',
            'available_to' => 'datetime',
        ];
    }

    /** @noinspection PhpUnused */
    protected function availableFrom(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: static fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null,
        );
    }

    /** @noinspection PhpUnused */
    protected function availableTo(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value) => $value ? Carbon::parse($value)->format('Y-m-d') : null,
            set: static fn (?string $value) => $value ? Carbon::parse($value)->endOfDay() : null,
        );
    }

    /** @noinspection PhpUnused */
    protected function startHour(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value, array $attributes) => Str::of($attributes['start_time'])->before(':')->toInteger(),
        );
    }

    /** @noinspection PhpUnused */
    protected function endHour(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value, array $attributes) => Str::of($attributes['end_time'])->before(':')->toInteger(),
        );
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(ShiftUser::class)->withPivot('id', 'shift_date');
    }

    public function getUsersOnDate(Carbon|string $date): BelongsToMany
    {
        return $this->users()->wherePivot('shift_date', is_string($date) ? $date : $date->toDateString());
    }

    /**
     * Only shifts that run on the date: its weekday is ticked, and it is inside their available from/to dates. For an
     * assignment, where the date is a column, use ShiftUser::whereShiftRunsOnAssignmentDate().
     *
     * @param  Builder<Shift>  $query
     */
    public function scopeRunningOn(Builder $query, DateTimeInterface|string $date): void
    {
        $day = CarbonImmutable::parse($date)->toDateString();

        $query
            ->where('shifts.'.self::weekdayColumn($date), true)
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_from')
                ->orWhereDate('shifts.available_from', '<=', $day))
            ->where(fn (Builder $query) => $query
                ->whereNull('shifts.available_to')
                ->orWhereDate('shifts.available_to', '>=', $day));
    }

    /**
     * The same rule as scopeRunningOn(), for checking a loaded shift against many dates without a query for each one.
     *
     * The weekday columns are passed in, so that they are worked out once and not again for every shift.
     *
     * @param  array<string, string>  $weekdayColumns  The weekdayColumn() of each date, keyed by date (YYYY-MM-DD)
     * @return array<int, string> The dates the shift runs on
     */
    public function datesRunningOn(array $weekdayColumns): array
    {
        $tickedColumns = array_filter(array_unique($weekdayColumns), fn (string $column) => $this->{$column});
        $availableFrom = $this->available_from;
        $availableTo = $this->available_to;

        return array_keys(array_filter(
            array_intersect($weekdayColumns, $tickedColumns),
            static fn (string $date) => ($availableFrom === null || $availableFrom <= $date)
                && ($availableTo === null || $availableTo >= $date),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * The column that says whether a shift runs on the date's weekday, such as day_monday.
     */
    public static function weekdayColumn(DateTimeInterface|string $date): string
    {
        // englishDayOfWeek, not dayName: dayName is translated, and the column names are in English.
        return 'day_'.strtolower(CarbonImmutable::parse($date)->englishDayOfWeek);
    }

    /**
     * Provenance is required: NULL is reserved for assignments made before it was recorded.
     */
    public function attachUserOnDate(User|int $user, Carbon|string $date, User $assignedBy, AssignmentSource $source): void
    {
        $this->users()->attach($user, [
            'shift_date' => $date,
            'assigned_by' => $assignedBy->getKey(),
            'assignment_source' => $source->value,
        ]);
    }

    public function detachUserOnDate(User|int $user, Carbon|string $date): int
    {
        return $this->getUsersOnDate($date)->detach($user);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty();
    }
}
