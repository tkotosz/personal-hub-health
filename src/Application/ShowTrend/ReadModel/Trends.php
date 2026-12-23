<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\ReadModel;

use App\Application\ShowTrend\Data\TrendQuery;
use RuntimeException;

/** The weigh-ins summed up. It can be down: that throws. */
interface Trends
{
    /** @throws RuntimeException the store is down */
    public function trend(TrendQuery $query): Trend;
}
