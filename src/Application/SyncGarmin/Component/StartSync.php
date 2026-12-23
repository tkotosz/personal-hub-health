<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Component;

use App\Application\SyncGarmin\Data\Started;
use App\Application\SyncGarmin\Data\SyncNow;
use App\Domain\SyncState;
use Psr\Clock\ClockInterface;

/** When it starts, and what is known of the syncs before it. */
final readonly class StartSync
{
    public function __construct(private SyncState $state, private ClockInterface $clock)
    {
    }

    public function __invoke(SyncNow $command): Started
    {
        return new Started($this->state->status(), $this->clock->now());
    }
}
