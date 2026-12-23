<?php

declare(strict_types=1);

namespace App\Application\AskSync;

use App\Application\AskSync\Component\KeepWish;
use App\Application\AskSync\Data\SyncWish;
use App\Domain\SyncStatus;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a sync asked for, which the worker then does. */
final readonly class AskSync
{
    /** @return Pipeline<SyncWish, SyncStatus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SyncWish::class, 'Ask sync')
            ->pipe(KeepWish::class);
    }
}
