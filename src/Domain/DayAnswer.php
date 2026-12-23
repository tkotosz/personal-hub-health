<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Garmin's answer for some days, for one kind: what it has, and how many of its records could not be understood.
 *
 * @template T of DayRecord
 */
final readonly class DayAnswer
{
    /** @param list<T> $records */
    public function __construct(public array $records, public int $notUnderstood = 0)
    {
    }
}
