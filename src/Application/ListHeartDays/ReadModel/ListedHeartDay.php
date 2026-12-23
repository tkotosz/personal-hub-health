<?php

declare(strict_types=1);

namespace App\Application\ListHeartDays\ReadModel;

use App\Domain\HeartDay;
use App\Domain\HrvNight;

/** A day's heart rate, with the heart rate variability of the night that ended on it, when there is one. */
final readonly class ListedHeartDay
{
    public function __construct(public HeartDay $heartRate, public ?HrvNight $hrv)
    {
    }
}
