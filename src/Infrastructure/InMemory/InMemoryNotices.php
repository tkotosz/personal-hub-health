<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\GarminProblem;
use App\Domain\Notices;
use DateTimeImmutable;

/** What the owner was told, in memory, for the tests: a failing streak once, as the notifier does. */
final class InMemoryNotices implements Notices
{
    /** @var array<int|string, GarminProblem> by when the streak began */
    public array $told = [];

    public function tell(GarminProblem $problem, DateTimeImmutable $failingSince): void
    {
        $this->told[$failingSince->format('U')] ??= $problem;
    }
}
