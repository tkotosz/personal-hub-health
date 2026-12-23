<?php

declare(strict_types=1);

namespace App\Application\ListWeighIns\Data;

use DateTimeImmutable;

/** The query: a page of weigh-ins, newest first, `first` of them after the one named; from a time, before another. */
final readonly class WeighInsQuery
{
    /** @param int<1, 100> $first */
    public function __construct(
        public int $first,
        public ?string $afterId = null,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $before = null,
    ) {
    }
}
