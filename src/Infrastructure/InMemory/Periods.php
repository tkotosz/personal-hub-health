<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ShowTrend\Data\PeriodLength;
use App\Domain\Day;
use RuntimeException;
use Safe\DateTimeImmutable;

/** A trend's periods, worked out in memory for the tests. */
final readonly class Periods
{
    public static function firstDay(Day $day, PeriodLength $by): string
    {
        $date = new DateTimeImmutable($day->asString());

        return match ($by) {
            PeriodLength::Day => $day->asString(),
            PeriodLength::Week => $date->modify('-' . ((int) $date->format('N') - 1) . ' days')->format('Y-m-d'),
            PeriodLength::Month => $date->format('Y-m-01'),
        };
    }

    public static function day(string $day): Day
    {
        $made = Day::from($day);

        return $made instanceof Day ? $made : throw new RuntimeException("$day is no day");
    }

    /** @param list<int|float|null> $values */
    public static function average(array $values): ?float
    {
        $known = array_filter($values, static fn (int|float|null $v): bool => $v !== null);

        return $known === [] ? null : array_sum($known) / count($known);
    }
}
