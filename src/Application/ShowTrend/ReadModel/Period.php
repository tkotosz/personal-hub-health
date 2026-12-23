<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\ReadModel;

use App\Domain\Day;

/**
 * A day, a week or a month with a weigh-in in it: the averages of all its weigh-ins (the fat and the
 * muscle of those that have them), the lightest and the heaviest.
 */
final readonly class Period
{
    /** @param positive-int $count */
    public function __construct(
        public Day $startsOn,
        public int $count,
        public float $averageGrams,
        public int $lowestGrams,
        public int $highestGrams,
        public ?float $bodyFatPercent,
        public ?float $muscleMassGrams,
    ) {
    }
}
