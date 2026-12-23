<?php

declare(strict_types=1);

namespace App\Application\ShowStatus;

use App\Application\ShowStatus\Component\ReadStatus;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Domain\SyncStatus;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: how following Garmin goes, for the owner and for the worker's schedule. */
final readonly class ShowStatus
{
    /** @return Pipeline<StatusQuery, SyncStatus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatusQuery::class, 'Show status')
            ->pipe(ReadStatus::class);
    }
}
