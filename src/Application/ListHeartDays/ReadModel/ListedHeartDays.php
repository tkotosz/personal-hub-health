<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays\ReadModel;

use App\Application\ListHeartDays\Data\HeartDaysQuery;
use RuntimeException;

/** The days as a list reads them, each with the heart rate variability of its night. It can be down: that throws. */
interface ListedHeartDays
{
    /** @throws RuntimeException the store is down */
    public function heartDayPage(HeartDaysQuery $query): HeartDayPage;
}
