<?php

declare(strict_types=1);

namespace App\Application\ShowBurned\Data;

use App\Domain\Day;

/** The query: the calories burned from a day through another. */
final readonly class BurnedQuery
{
    public function __construct(public Day $from, public Day $through)
    {
    }
}
