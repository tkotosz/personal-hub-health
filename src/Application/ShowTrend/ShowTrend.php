<?php

declare(strict_types=1);

namespace App\Application\ShowTrend;

use App\Application\ShowTrend\Component\SumUp;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Trend;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how the weight went, by day, week or month. */
final readonly class ShowTrend
{
    /** @return Pipeline<TrendQuery, Trend, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TrendQuery::class, 'Show trend')
            ->pipe(SumUp::class);
    }
}
