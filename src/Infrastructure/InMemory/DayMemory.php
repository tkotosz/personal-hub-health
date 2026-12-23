<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Day;
use App\Domain\DayChanges;
use App\Domain\DayRecord;
use App\Domain\Days;

/**
 * One record a day in memory, for the tests: what the three kinds of them do alike.
 *
 * @template T of DayRecord
 */
final class DayMemory
{
    /** @var array<string, T> by day */
    private array $records = [];

    /** @return list<T> the oldest first */
    public function of(Days $days): array
    {
        return array_values(array_filter(
            $this->sorted(),
            static fn (DayRecord $record): bool => $days->include($record->day()),
        ));
    }

    /** @param DayChanges<T> $changes */
    public function apply(DayChanges $changes): void
    {
        foreach ([...$changes->added, ...$changes->changed] as $record) {
            $this->records[$record->day()->asString()] = $record;
        }
        foreach ($changes->removed as $record) {
            unset($this->records[$record->day()->asString()]);
        }
    }

    /** @return list<T> the oldest first */
    public function within(?Day $from, ?Day $before): array
    {
        return array_values(array_filter($this->sorted(), static fn (DayRecord $record): bool
            => ($from === null || !$record->day()->isBefore($from))
            && ($before === null || $record->day()->isBefore($before))));
    }

    /** @return T|null */
    public function on(Day $day): ?DayRecord
    {
        return $this->records[$day->asString()] ?? null;
    }

    /** @return list<T> */
    private function sorted(): array
    {
        ksort($this->records);

        return array_values($this->records);
    }
}
