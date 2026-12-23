<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\Day;
use DateTimeImmutable;
use DateTimeZone;

/** The values Garmin's answers have in common, read out of JSON: null for what is not there or is something else. */
final readonly class Value
{
    /** @param array<array-key, mixed> $from */
    public static function int(array $from, string $name): ?int
    {
        $value = $from[$name] ?? null;

        return is_int($value) || is_float($value) ? (int) round($value) : null;
    }

    /**
     * @param array<array-key, mixed> $from
     * @return array<array-key, mixed> empty when it is no object
     */
    public static function object(array $from, string $name): array
    {
        $value = $from[$name] ?? null;

        return is_array($value) ? $value : [];
    }

    /** @param array<array-key, mixed> $from */
    public static function day(array $from): ?Day
    {
        $value = $from['calendarDate'] ?? null;
        $day = is_string($value) ? Day::from($value) : null;

        return $day instanceof Day ? $day : null;
    }

    /**
     * Milliseconds since 1970; of a `…Local` time those of the clock on the wall, as if it were in UTC.
     *
     * @param array<array-key, mixed> $from
     */
    public static function time(array $from, string $name): ?DateTimeImmutable
    {
        $value = $from[$name] ?? null;
        if (!is_int($value) || $value < 0) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('U', (string) intdiv($value, 1000), new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
