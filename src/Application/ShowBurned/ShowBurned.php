<?php

declare(strict_types=1);

namespace App\Application\ShowBurned;

use App\Application\ShowBurned\Component\ReadBurned;
use App\Application\ShowBurned\Data\BurnedQuery;
use App\Application\ShowBurned\ReadModel\BurnedCourse;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the calories burned day by day, and how many a day is usual. */
final readonly class ShowBurned
{
    /** @return Pipeline<BurnedQuery, BurnedCourse, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(BurnedQuery::class, 'Show burned')
            ->pipe(ReadBurned::class);
    }
}
