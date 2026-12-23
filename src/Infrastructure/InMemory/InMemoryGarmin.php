<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\GarminProblem;
use App\Domain\Reading;
use App\Domain\Readings;

/** A Garmin account in memory, for the tests: its readings, or the problem it answers with. */
final class InMemoryGarmin implements Garmin
{
    /** @var array<string, Reading> by time */
    public array $readings = [];
    public int $notUnderstood = 0;
    public ?GarminProblem $problem = null;

    /** @var list<Days> the days it was asked for */
    public array $askedFor = [];

    public function readings(Days $days): Readings|GarminProblem
    {
        $this->askedFor[] = $days;

        return $this->problem ?? new Readings(
            array_values(array_filter($this->readings, static fn (Reading $r): bool => $days->include($r->day))),
            $this->notUnderstood,
        );
    }
}
