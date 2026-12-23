<?php

declare(strict_types=1);

namespace App\Application\ListNights;

use App\Application\ListNights\Component\FindNights;
use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ReadModel\NightPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the nights, newest first. */
final readonly class ListNights
{
    /** @return Pipeline<NightsQuery, NightPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NightsQuery::class, 'List nights')
            ->pipe(FindNights::class);
    }
}
