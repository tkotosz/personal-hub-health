<?php

declare(strict_types=1);

namespace App\Application\AskSync\Component;

use App\Application\AskSync\Data\SyncWish;
use App\Domain\SyncState;
use App\Domain\SyncStatus;
use Psr\Clock\ClockInterface;

/** The wish kept for the worker, which looks for one every few seconds. */
final readonly class KeepWish
{
    public function __construct(private SyncState $state, private ClockInterface $clock)
    {
    }

    public function __invoke(SyncWish $wish): SyncStatus
    {
        $this->state->ask($wish->wholeHistory, $this->clock->now());

        return $this->state->status();
    }
}
