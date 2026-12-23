<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the hub has to do to have what Garmin has of one kind: records to add, to change and to remove.
 *
 * @template T of DayRecord
 */
final readonly class DayChanges
{
    /**
     * @param list<T> $added
     * @param list<T> $changed as they are now
     * @param list<T> $removed
     */
    public function __construct(public array $added = [], public array $changed = [], public array $removed = [])
    {
    }

    /**
     * What Garmin has, against what the hub keeps of the same days. One gone from Garmin is removed only when the
     * answer can be trusted to be whole (as with weigh-ins), and only from `$removableFrom` on: Garmin may drop
     * what is old, and the hub is where it stays.
     *
     * @template R of DayRecord
     * @param list<R> $kept
     * @param DayAnswer<R> $garmin
     * @return self<R>
     */
    public static function between(array $kept, DayAnswer $garmin, Day $removableFrom): self
    {
        $byDay = [];
        foreach ($kept as $record) {
            $byDay[$record->day()->asString()] = $record;
        }
        $given = [];
        foreach ($garmin->records as $record) {
            $given[$record->day()->asString()] = $record;
        }
        $added = [];
        $changed = [];
        foreach ($given as $day => $record) {
            $known = $byDay[$day] ?? null;
            if ($known === null) {
                $added[] = $record;
            } elseif (!$known->equals($record)) {
                $changed[] = $record;
            }
        }
        $isWhole = $given !== [] && $garmin->notUnderstood === 0;
        $gone = $isWhole ? array_diff_key($byDay, $given) : [];

        return new self($added, $changed, array_values(array_filter(
            $gone,
            static fn (DayRecord $record): bool => !$record->day()->isBefore($removableFrom),
        )));
    }

    public function none(): bool
    {
        return $this->added === [] && $this->changed === [] && $this->removed === [];
    }
}
