<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Component;

use App\Application\ShowStatus\Data\StatusQuery;
use App\Domain\SyncState;
use App\Domain\SyncStatus;

/** The status as it is kept. */
final readonly class ReadStatus
{
    public function __construct(private SyncState $state)
    {
    }

    public function __invoke(StatusQuery $query): SyncStatus
    {
        return $this->state->status();
    }
}
