<?php

declare(strict_types=1);

namespace App\Application\ShowSleepTrend\ReadModel;

/** The periods with a night, the oldest first; one without any is left out. */
final readonly class SleepTrend
{
    /** @param list<SleepPeriod> $periods */
    public function __construct(public array $periods)
    {
    }
}
