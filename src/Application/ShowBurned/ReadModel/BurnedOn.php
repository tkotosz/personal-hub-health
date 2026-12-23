<?php

declare(strict_types=1);

namespace App\Application\ShowBurned\ReadModel;

use App\Domain\BurnedDay;
use App\Domain\Day;

/**
 * A day with the calories burned on it, when Garmin knows them, and what the owner usually burned in a day in the
 * weeks before.
 */
final readonly class BurnedOn
{
    public function __construct(public Day $day, public ?BurnedDay $burned, public ?float $usual)
    {
    }
}
