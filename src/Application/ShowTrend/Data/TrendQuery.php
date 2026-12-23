<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\Data;

use DateTimeImmutable;

/** The query: the weight summed up by day, week or month, from a time, before another. */
final readonly class TrendQuery
{
    public function __construct(
        public PeriodLength $by,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $before = null,
    ) {
    }
}
