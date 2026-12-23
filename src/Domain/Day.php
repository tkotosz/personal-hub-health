<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

use function Safe\preg_match;

/** A calendar day (`2026-12-21`), without a time or a time zone. */
final readonly class Day
{
    private function __construct(private string $day)
    {
    }

    public static function from(string $day): self|InvalidValue
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) !== 1) {
            return new InvalidValue('day');
        }
        [$year, $month, $dayOfMonth] = array_map(intval(...), explode('-', $day)) + [0, 0, 0];

        return checkdate($month, $dayOfMonth, $year) ? new self($day) : new InvalidValue('day');
    }

    /** The day of a time, in the time's own zone. */
    public static function of(DateTimeImmutable $time): self
    {
        return new self($time->format('Y-m-d'));
    }

    /** So many days later, or earlier when negative. */
    public function plus(int $days): self
    {
        return self::of(new SafeDateTimeImmutable($this->day)->modify(sprintf('%+d days', $days)));
    }

    /** The Monday of its week. */
    public function monday(): self
    {
        return $this->plus(1 - (int) new SafeDateTimeImmutable($this->day)->format('N'));
    }

    public function asString(): string
    {
        return $this->day;
    }

    public function equals(self $other): bool
    {
        return $this->day === $other->day;
    }

    public function isBefore(self $other): bool
    {
        return $this->day < $other->day;
    }
}
