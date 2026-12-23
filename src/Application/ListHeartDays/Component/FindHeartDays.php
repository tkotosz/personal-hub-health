<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays\Component;

use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ReadModel\HeartDayPage;
use App\Application\ListHeartDays\ReadModel\ListedHeartDays;

/** The page asked for, found by the store. */
final readonly class FindHeartDays
{
    public function __construct(private ListedHeartDays $store)
    {
    }

    public function __invoke(HeartDaysQuery $query): HeartDayPage
    {
        return $this->store->heartDayPage($query);
    }
}
