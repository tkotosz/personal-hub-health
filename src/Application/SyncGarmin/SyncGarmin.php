<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin;

use App\Application\SyncGarmin\Component\FollowGarmin;
use App\Application\SyncGarmin\Component\KeepStatus;
use App\Application\SyncGarmin\Component\StartSync;
use App\Application\SyncGarmin\Data\Synced;
use App\Application\SyncGarmin\Data\SyncNow;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: Garmin asked for each kind, the hub's records made what Garmin has, how it went kept. Stopped
 * in the middle, the next one does what is left: nothing in it adds up.
 */
final readonly class SyncGarmin
{
    /** @return Pipeline<SyncNow, Synced, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SyncNow::class, 'Sync Garmin')
            ->pipe(StartSync::class)
            ->pipe(FollowGarmin::class)
            ->pipe(KeepStatus::class);
    }
}
