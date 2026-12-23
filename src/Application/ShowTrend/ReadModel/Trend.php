<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\ReadModel;

/** The periods with a weigh-in, the oldest first; one without any is left out. */
final readonly class Trend
{
    /** @param list<Period> $periods */
    public function __construct(public array $periods)
    {
    }
}
