<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend\Data;

use App\Application\ShowTrend\Data\PeriodLength;
use App\Domain\Day;

/** The query: the heart rate summed up by day, week or month, from a day, before another. */
final readonly class HeartTrendQuery
{
    public function __construct(public PeriodLength $by, public ?Day $from = null, public ?Day $before = null)
    {
    }
}
