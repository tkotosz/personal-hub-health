<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend\ReadModel;

/** The periods with a day in them, the oldest first; one without any is left out. */
final readonly class HeartTrend
{
    /** @param list<HeartPeriod> $periods */
    public function __construct(public array $periods)
    {
    }
}
