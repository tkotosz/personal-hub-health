<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where the sync's status is kept. It can be down: that throws. */
interface SyncState
{
    /** @throws RuntimeException the store is down */
    public function status(): SyncStatus;

    /**
     * Keeps how a sync ended. What was asked for before it started is done with it; what was asked for
     * since stays asked.
     *
     * @throws RuntimeException the store is down
     */
    public function finish(SyncStatus $status, DateTimeImmutable $startedAt): void;

    /**
     * Asks for a sync. Asking for the whole history is not undone by asking for a usual one after it.
     *
     * @throws RuntimeException the store is down
     */
    public function ask(bool $wholeHistory, DateTimeImmutable $at): void;
}
