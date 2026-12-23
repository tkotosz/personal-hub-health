<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend\Component;

use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartTrend;
use App\Application\ShowHeartTrend\ReadModel\HeartTrends;
use App\Domain\Day;
use Psr\Clock\ClockInterface;

/** The periods asked for, summed up by the store, without today: its heart rate is not done yet. */
final readonly class SumUpHeart
{
    public function __construct(private HeartTrends $store, private ClockInterface $clock)
    {
    }

    public function __invoke(HeartTrendQuery $query): HeartTrend
    {
        $today = Day::of($this->clock->now());
        $before = $query->before === null || $today->isBefore($query->before) ? $today : $query->before;

        return $this->store->heartTrend(new HeartTrendQuery($query->by, $query->from, $before));
    }
}
