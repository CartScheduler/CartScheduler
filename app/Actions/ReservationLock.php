<?php

namespace App\Actions;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One lock for every change to who is on a shift. The checks (already booked, overlapping shift, brother needed,
 * shift full) must run inside it together with the change: checked outside it, two requests at the same moment could
 * both pass and both be saved.
 *
 * Cache locks are not re-entrant, so take it once, around the checks and the change, and not again inside.
 */
class ReservationLock
{
    public const string NAME = 'shift_reservation';

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws LockTimeoutException
     */
    public function run(Closure $callback): mixed
    {
        return Cache::lock(self::NAME, 10)->block(10, $callback);
    }
}
