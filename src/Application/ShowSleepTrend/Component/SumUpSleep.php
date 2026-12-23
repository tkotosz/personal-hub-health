<?php

declare(strict_types=1);

namespace App\Application\ShowSleepTrend\Component;

use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepTrend;
use App\Application\ShowSleepTrend\ReadModel\SleepTrends;

/** The periods asked for, summed up by the store. */
final readonly class SumUpSleep
{
    public function __construct(private SleepTrends $store)
    {
    }

    public function __invoke(SleepTrendQuery $query): SleepTrend
    {
        return $this->store->sleepTrend($query);
    }
}
