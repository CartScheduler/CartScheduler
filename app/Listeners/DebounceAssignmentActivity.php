<?php

namespace App\Listeners;

use App\Actions\LogAssignmentActivity;
use App\Enums\CacheKey;
use App\Events\AssignmentMade;
use App\Events\AssignmentRemoved;
use App\Jobs\RecordAssignmentActivity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Logs assignment changes only once they have settled, so a volunteer removed and put back on the same shift
 * (or put on and removed again) within the window leaves no entry. Each change restarts the window; when it
 * ends, RecordAssignmentActivity logs the latest change only if it differs from the state before the first one.
 *
 * Needs a queue to wait: with QUEUE_CONNECTION=sync every change is logged straight away. Registered by event discovery.
 */
readonly class DebounceAssignmentActivity
{
    public const int WINDOW_MINUTES = 10;

    /**
     * Long enough to outlast a stopped queue worker, so a late job still finds its pending change.
     */
    public const int PENDING_TTL_DAYS = 7;

    public function __construct(private LogAssignmentActivity $logAssignmentActivity) {}

    public function handle(AssignmentMade|AssignmentRemoved $event): void
    {
        if (config('queue.default') === 'sync') {
            $this->logAssignmentActivity->execute($event);

            return;
        }

        $key = self::pendingKey($event->shiftId, $event->volunteerId, $event->shiftDate);

        Cache::lock($key.':lock', 10)->block(10, function () use ($event, $key) {
            /** @var array{token: string, was_assigned: bool}|null $pending */
            $pending = Cache::get($key);
            $wasAssigned = $pending['was_assigned'] ?? ! $event->isAssigned();
            $token = (string) Str::uuid();

            Cache::put($key, ['token' => $token, 'was_assigned' => $wasAssigned], now()->addDays(self::PENDING_TTL_DAYS));

            RecordAssignmentActivity::dispatch($event, $key, $token, $wasAssigned)
                ->delay(now()->addMinutes(self::WINDOW_MINUTES));
        });
    }

    public static function pendingKey(int $shiftId, int $volunteerId, string $shiftDate): string
    {
        return CacheKey::PendingAssignmentActivity->value.":{$shiftId}:{$volunteerId}:{$shiftDate}";
    }
}
