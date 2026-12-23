<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\SyncState;
use App\Domain\SyncStatus;
use DateTimeImmutable;

/** The sync's status in memory, for the tests. */
final class InMemorySyncState implements SyncState
{
    private SyncStatus $status;
    private ?DateTimeImmutable $askedAt = null;
    private bool $historyAsked = false;

    public function __construct()
    {
        $this->status = new SyncStatus();
    }

    public function status(): SyncStatus
    {
        $kept = $this->status;

        return new SyncStatus(
            $kept->lastSyncAt,
            $kept->lastSuccessAt,
            $kept->failingSince,
            $kept->problem,
            $kept->historiesRead,
            $this->askedAt !== null,
            $this->historyAsked,
        );
    }

    public function finish(SyncStatus $status, DateTimeImmutable $startedAt): void
    {
        $this->status = $status;
        if ($this->askedAt !== null && $this->askedAt <= $startedAt) {
            $this->askedAt = null;
            $this->historyAsked = false;
        }
    }

    public function ask(bool $wholeHistory, DateTimeImmutable $at): void
    {
        $this->askedAt = $at;
        $this->historyAsked = $this->historyAsked || $wholeHistory;
    }
}
