<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where the records of one kind are kept, one a day. It can be down, as a database can: that throws.
 *
 * @template T of DayRecord
 */
interface DayRecords
{
    /**
     * Those of the days given, the oldest first.
     *
     * @return list<T>
     * @throws RuntimeException the store is down
     */
    public function of(Days $days): array;

    /**
     * Makes the changes, all or none. Announced, what is new has its event saved with it, for a kind that has one.
     *
     * @param DayChanges<T> $changes
     * @throws RuntimeException the store is down
     */
    public function apply(DayChanges $changes, bool $announce): void;
}
