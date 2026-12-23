<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays;

use App\Application\ListHeartDays\Component\FindHeartDays;
use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ReadModel\HeartDayPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the heart rates of the days, newest first. */
final readonly class ListHeartDays
{
    /** @return Pipeline<HeartDaysQuery, HeartDayPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(HeartDaysQuery::class, 'List heart days')
            ->pipe(FindHeartDays::class);
    }
}
