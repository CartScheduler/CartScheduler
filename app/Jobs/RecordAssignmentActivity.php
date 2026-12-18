<?php

namespace App\Jobs;

use App\Actions\LogAssignmentActivity;
use App\Events\AssignmentChanged;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Queued by DebounceAssignmentActivity for each assignment change, delayed by its window. Only the job for the
 * latest change does anything: it logs that change unless the volunteer ended up as they were before the first one.
 */
class RecordAssignmentActivity implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly AssignmentChanged $change,
        public readonly string $pendingKey,
        public readonly string $token,
        public readonly bool $wasAssigned,
    ) {}

    public function handle(LogAssignmentActivity $logAssignmentActivity): void
    {
        $isLatest = Cache::lock($this->pendingKey.':lock', 10)->block(10, function (): bool {
            /** @var array{token: string, was_assigned: bool}|null $pending */
            $pending = Cache::get($this->pendingKey);
            if ($pending !== null && $pending['token'] !== $this->token) {
                return false;
            }

            Cache::forget($this->pendingKey);

            return true;
        });

        if ($isLatest && $this->change->isAssigned() !== $this->wasAssigned) {
            $logAssignmentActivity->execute($this->change);
        }
    }
}
