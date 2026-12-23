<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays\Data;

use App\Domain\Day;

/** The query: a page of days, newest first, `first` of them after the day named; from a day, before another. */
final readonly class HeartDaysQuery
{
    /** @param int<1, 100> $first */
    public function __construct(
        public int $first,
        public ?Day $after = null,
        public ?Day $from = null,
        public ?Day $before = null,
    ) {
    }
}
