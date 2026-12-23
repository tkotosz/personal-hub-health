<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Data;

use App\Domain\SyncStatus;
use DateTimeImmutable;

/** A sync started: when, and the status before it. */
final readonly class Started
{
    public function __construct(public SyncStatus $before, public DateTimeImmutable $at)
    {
    }
}
