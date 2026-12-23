<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Component;

use App\Application\SyncWeighIns\Data\Asked;
use App\Application\SyncWeighIns\Data\Followed;
use App\Domain\Changes;
use App\Domain\GarminProblem;
use App\Domain\WeighIns;

/** The hub's weigh-ins of those days made what Garmin has. The first history coming in is not announced. */
final readonly class FollowGarmin
{
    public function __construct(private WeighIns $weighIns)
    {
    }

    public function __invoke(Asked $asked): Followed
    {
        if ($asked->answer instanceof GarminProblem) {
            return new Followed($asked, new Changes());
        }
        $changes = Changes::between($this->weighIns->of($asked->days), $asked->answer);
        if (!$changes->none()) {
            $this->weighIns->apply($changes, $asked->before->historyRead);
        }

        return new Followed($asked, $changes);
    }
}
