<?php

declare(strict_types=1);

namespace App\Application\AskSync\Data;

/** The command: a sync, soon; of the whole history or of the last days. */
final readonly class SyncWish
{
    public function __construct(public bool $wholeHistory)
    {
    }
}
