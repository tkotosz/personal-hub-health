<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Data;

use App\Domain\Changes;

/** What changed in the hub, with what led to it. */
final readonly class Followed
{
    public function __construct(public Asked $asked, public Changes $changes)
    {
    }
}
