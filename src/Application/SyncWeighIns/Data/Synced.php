<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Data;

use App\Domain\Changes;
use App\Domain\GarminProblem;
use App\Domain\Readings;

/** The result: what changed in the hub, and what Garmin answered (its problem, when it had one). */
final readonly class Synced
{
    public function __construct(public Changes $changes, public Readings|GarminProblem $answer)
    {
    }
}
