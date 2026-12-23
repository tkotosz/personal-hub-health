<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend\ReadModel;

use App\Domain\Day;

/**
 * A day, a week or a month with a heart rate in it: the resting one on average, at its lowest and highest
 * (of the days that have it), and the average heart rate variability of the nights that have it.
 */
final readonly class HeartPeriod
{
    /** @param positive-int $count */
    public function __construct(
        public Day $startsOn,
        public int $count,
        public ?float $averageResting,
        public ?int $lowestResting,
        public ?int $highestResting,
        public ?float $averageHrv,
    ) {
    }
}
