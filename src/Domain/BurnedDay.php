<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The calories (kcal) burned on a day: all of them, and how many of those by moving. The rest is what the body
 * needs at rest.
 */
final readonly class BurnedDay implements DayRecord
{
    private const int HIGHEST = 30_000;

    private function __construct(private Day $day, public int $total, public int $active)
    {
    }

    public static function from(Day $day, int $total, int $active): self|InvalidValue
    {
        return $total > 0 && $total <= self::HIGHEST && $active >= 0 && $active <= $total
            ? new self($day, $total, $active)
            : new InvalidValue('calories burned');
    }

    public function day(): Day
    {
        return $this->day;
    }

    public function resting(): int
    {
        return $this->total - $this->active;
    }

    public function equals(DayRecord $other): bool
    {
        return $other instanceof self
            && $this->day->equals($other->day)
            && $this->total === $other->total
            && $this->active === $other->active;
    }
}
