<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns;

use App\Application\SyncWeighIns\Component\AskGarmin;
use App\Application\SyncWeighIns\Component\FollowGarmin;
use App\Application\SyncWeighIns\Component\KeepStatus;
use App\Application\SyncWeighIns\Data\Synced;
use App\Application\SyncWeighIns\Data\SyncNow;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: Garmin asked, the hub's weigh-ins made what Garmin has, how it went kept. Stopped in
 * the middle, the next one does what is left: nothing in it adds up.
 */
final readonly class SyncWeighIns
{
    /** @return Pipeline<SyncNow, Synced, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SyncNow::class, 'Sync weigh-ins')
            ->pipe(AskGarmin::class)
            ->pipe(FollowGarmin::class)
            ->pipe(KeepStatus::class);
    }
}
