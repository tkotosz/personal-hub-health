<?php

declare(strict_types=1);

namespace App\Application\ListNights\ReadModel;

use App\Domain\Night;

/** A page of nights, newest first: whether more follow, and how many there are in the days asked for. */
final readonly class NightPage
{
    /** @param list<Night> $nights */
    public function __construct(public array $nights, public bool $hasNextPage, public int $totalCount)
    {
    }
}
