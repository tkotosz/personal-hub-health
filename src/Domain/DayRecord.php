<?php

declare(strict_types=1);

namespace App\Domain;

/** What Garmin has once for a day: the day says which one it is. */
interface DayRecord
{
    public function day(): Day;

    public function equals(DayRecord $other): bool;
}
