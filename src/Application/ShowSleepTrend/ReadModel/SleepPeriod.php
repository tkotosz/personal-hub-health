<?php

declare(strict_types=1);

namespace App\Application\ShowSleepTrend\ReadModel;

use App\Domain\Day;

/**
 * A day, a week or a month with a night in it: how long the owner slept, on average, at least and at most;
 * the averages of the phases, the score and the heart rate of the nights that have them.
 */
final readonly class SleepPeriod
{
    /** @param positive-int $count */
    public function __construct(
        public Day $startsOn,
        public int $count,
        public float $averageSeconds,
        public int $shortestSeconds,
        public int $longestSeconds,
        public ?float $deepSeconds,
        public ?float $lightSeconds,
        public ?float $remSeconds,
        public ?float $awakeSeconds,
        public ?float $score,
        public ?float $heartRate,
    ) {
    }
}
