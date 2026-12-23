<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Tells the owner, on their devices, of a problem only they can solve. */
interface Notices
{
    /**
     * One streak of failures is told once, however often this is called for it.
     *
     * @throws RuntimeException it could not be passed on
     */
    public function tell(GarminProblem $problem, DateTimeImmutable $failingSince): void;
}
