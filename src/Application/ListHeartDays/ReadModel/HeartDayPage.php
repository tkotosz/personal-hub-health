<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays\ReadModel;

/** A page of days, newest first: whether more follow, and how many there are in the days asked for. */
final readonly class HeartDayPage
{
    /** @param list<ListedHeartDay> $days */
    public function __construct(public array $days, public bool $hasNextPage, public int $totalCount)
    {
    }
}
