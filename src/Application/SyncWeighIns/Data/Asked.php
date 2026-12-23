<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Data;

use App\Domain\Days;
use App\Domain\GarminProblem;
use App\Domain\Readings;
use App\Domain\SyncStatus;
use DateTimeImmutable;

/** Garmin asked: for which days, when, what it answered, and the status before it. */
final readonly class Asked
{
    public function __construct(
        public SyncStatus $before,
        public DateTimeImmutable $startedAt,
        public Days $days,
        public Readings|GarminProblem $answer,
    ) {
    }
}
