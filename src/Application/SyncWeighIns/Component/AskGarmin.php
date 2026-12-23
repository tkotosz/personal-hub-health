<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Component;

use App\Application\SyncWeighIns\Data\Asked;
use App\Application\SyncWeighIns\Data\SyncNow;
use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\SyncState;
use Psr\Clock\ClockInterface;

/** Garmin asked for the last days, or for everything: the first time, and when the owner wants it. */
final readonly class AskGarmin
{
    public function __construct(private SyncState $state, private Garmin $garmin, private ClockInterface $clock)
    {
    }

    public function __invoke(SyncNow $command): Asked
    {
        $now = $this->clock->now();
        $status = $this->state->status();
        $days = $status->wantsHistory() ? Days::all($now) : Days::recent($now);

        return new Asked($status, $now, $days, $this->garmin->readings($days));
    }
}
