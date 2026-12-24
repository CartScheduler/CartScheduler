<?php

namespace App\Actions;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GetLocationsForShifts
{
    public function execute(string $date, ?User $user = null, ?array $userFields = null): Collection
    {
        return Location::query()
            ->with([
                'shifts' => fn (HasMany $query) => $query
                    ->where('shifts.is_enabled', true)
                    ->runningOn($date)
                    ->when(
                        // If the user is restricted, then...
                        value: $user?->is_restricted,
                        callback: fn (Builder $query) => $query
                            // Exclude shifts that the user isn't rostered on to
                            ->whereHas('users', fn (Builder $query) => $query
                                ->where('user_id', $user->id)
                                ->where('shift_date', $date))
                    )
                    ->orderBy('shifts.start_time'),
                'shifts.users' => fn (BelongsToMany $query) => $query
                    ->where('shift_user.shift_date', '=', $date)
                    ->when($userFields, fn (Builder $query) => $query->select($this->mapUserFields($userFields)))
                    ->when($user?->is_restricted, fn (Builder $query) => $query
                        ->where(fn (Builder $query) => $query
                            ->whereRaw('shift_user.shift_id in (select shift_id from shift_user where user_id = ? AND shift_date = ?)',
                                [$user->id, $date])
                            ->whereRaw('shift_user.shift_date in (select shift_date from shift_user where user_id = ? AND shift_date = ?)',
                                [$user->id, $date])
                        )
                    ),
            ]
            )
            ->when(
                // If the user is restricted, then...
                value: $user?->is_restricted,
                callback: fn (Builder $query) => $query
                    // Exclude locations that don't have a shift for the user
                    ->whereHas('shifts', fn (Builder $query) => $query
                        ->whereHas('users', fn (Builder $query) => $query
                            ->where('user_id', $user->id)
                            ->where('shift_date', $date))
                    )
            )
            ->where('locations.is_enabled', true)
            ->get();
    }

    /**
     * @return string[]
     */
    protected function mapUserFields(array $userFields): array
    {
        return Arr::map($userFields, static function (string $item) {
            if (Str::startsWith($item, 'users.')) {
                return $item;
            }

            return "users.$item";
        });
    }
}
