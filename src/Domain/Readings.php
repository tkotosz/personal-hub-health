<?php

declare(strict_types=1);

namespace App\Domain;

/** Garmin's answer for some days: what it has, and whether every one of its readings could be understood. */
final readonly class Readings
{
    /** @param list<Reading> $readings */
    public function __construct(public array $readings, public int $notUnderstood = 0)
    {
    }
}
