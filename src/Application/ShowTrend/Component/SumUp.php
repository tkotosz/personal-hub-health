<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\Component;

use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ReadModel\Trends;

/** The periods asked for, summed up by the store. */
final readonly class SumUp
{
    public function __construct(private Trends $trends)
    {
    }

    public function __invoke(TrendQuery $query): Trend
    {
        return $this->trends->trend($query);
    }
}
