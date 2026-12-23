<?php

declare(strict_types=1);

namespace App\Application\ListWeighIns\ReadModel;

use App\Domain\WeighIn;

/** A page of weigh-ins, newest first: whether more follow, and how many there are in the time asked for. */
final readonly class WeighInPage
{
    /** @param list<WeighIn> $weighIns */
    public function __construct(public array $weighIns, public bool $hasNextPage, public int $totalCount)
    {
    }
}
