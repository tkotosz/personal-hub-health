<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Day;
use App\Domain\DayChanges;
use App\Domain\Days;
use App\Domain\HrvNight;
use App\Domain\HrvNights;

/** The heart rate variability of the nights in memory, for the tests. */
final class InMemoryHrvNights implements HrvNights
{
    /** @var DayMemory<HrvNight> */
    private readonly DayMemory $nights;

    public function __construct()
    {
        $this->nights = new DayMemory();
    }

    public function of(Days $days): array
    {
        return $this->nights->of($days);
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->nights->apply($changes);
    }

    public function on(Day $day): ?HrvNight
    {
        return $this->nights->on($day);
    }
}
