<?php

declare(strict_types=1);

namespace App\Application\ShowSleepTrend;

use App\Application\ShowSleepTrend\Component\SumUpSleep;
use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepTrend;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how the sleep went, by day, week or month. */
final readonly class ShowSleepTrend
{
    /** @return Pipeline<SleepTrendQuery, SleepTrend, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SleepTrendQuery::class, 'Show sleep trend')
            ->pipe(SumUpSleep::class);
    }
}
