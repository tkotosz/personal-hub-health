<?php

declare(strict_types=1);

namespace App\Application\ShowSleepTrend\ReadModel;

use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use RuntimeException;

/** The nights summed up. It can be down: that throws. */
interface SleepTrends
{
    /** @throws RuntimeException the store is down */
    public function sleepTrend(SleepTrendQuery $query): SleepTrend;
}
