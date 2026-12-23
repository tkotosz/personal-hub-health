<?php

declare(strict_types=1);

namespace App\Application\ShowHeartTrend;

use App\Application\ShowHeartTrend\Component\SumUpHeart;
use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartTrend;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how the resting heart rate and its variability went, by day, week or month. */
final readonly class ShowHeartTrend
{
    /** @return Pipeline<HeartTrendQuery, HeartTrend, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(HeartTrendQuery::class, 'Show heart trend')
            ->pipe(SumUpHeart::class);
    }
}
