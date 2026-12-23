<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\BurnedDay;
use App\Domain\BurnedDays;
use App\Domain\DayChanges;
use App\Domain\Days;

/** The calories burned on the days, in memory, for the tests. */
final class InMemoryBurnedDays implements BurnedDays
{
    /** @var DayMemory<BurnedDay> */
    private readonly DayMemory $days;

    public function __construct()
    {
        $this->days = new DayMemory();
    }

    public function of(Days $days): array
    {
        return $this->days->of($days);
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->days->apply($changes);
    }
}
