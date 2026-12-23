<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend\ReadModel;

use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use RuntimeException;

/** The heart rates of the days summed up, with the heart rate variability of their nights. It can be down: that throws. */
interface HeartTrends
{
    /** @throws RuntimeException the store is down */
    public function heartTrend(HeartTrendQuery $query): HeartTrend;
}
