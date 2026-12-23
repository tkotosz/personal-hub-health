<?php

declare(strict_types=1);

namespace App\Application\ShowBurned\ReadModel;

/** Every day asked for, the oldest first. */
final readonly class BurnedCourse
{
    /** @param list<BurnedOn> $days */
    public function __construct(public array $days)
    {
    }
}
