<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\BodyComposition;
use App\Domain\Day;
use App\Domain\Reading;
use App\Domain\Readings;
use App\Domain\Weight;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Garmin's answer about weight, read: `dailyWeightSummaries`, one a day, each with all its measurements
 * in `allWeightMetrics`. Masses are in grams, times in milliseconds since 1970 (`timestampGMT`; `date` is
 * the same in the owner's zone, which `calendarDate` says better).
 */
final readonly class WeightAnswer
{
    /** The readings, or null when this is no answer about weight. */
    public static function read(mixed $answer): ?Readings
    {
        if (!is_array($answer) || !is_array($answer['dailyWeightSummaries'] ?? null)) {
            return null;
        }
        $readings = [];
        $notUnderstood = 0;
        foreach ($answer['dailyWeightSummaries'] as $summary) {
            $metrics = is_array($summary) ? $summary['allWeightMetrics'] ?? null : null;
            foreach (is_array($metrics) ? $metrics : [null] as $metric) {
                $reading = is_array($metric) ? self::reading($metric) : null;
                if ($reading === null) {
                    ++$notUnderstood;
                } else {
                    $readings[] = $reading;
                }
            }
        }

        return new Readings($readings, $notUnderstood);
    }

    /** @param array<array-key, mixed> $metric */
    private static function reading(array $metric): ?Reading
    {
        $milliseconds = $metric['timestampGMT'] ?? null;
        $grams = self::number($metric['weight'] ?? null);
        if (!is_int($milliseconds) || $milliseconds < 0 || $grams === null) {
            return null;
        }
        $at = DateTimeImmutable::createFromFormat(
            'U.v',
            sprintf('%d.%03d', intdiv($milliseconds, 1000), $milliseconds % 1000),
            new DateTimeZone('UTC'),
        );
        $day = Day::from(is_string($metric['calendarDate'] ?? null) ? $metric['calendarDate'] : '');
        $weight = Weight::fromGrams((int) round($grams));
        if ($at === false || !$day instanceof Day || !$weight instanceof Weight) {
            return null;
        }

        return new Reading($at, $day, $weight, new BodyComposition(
            self::rounded($metric['bmi'] ?? null),
            self::rounded($metric['bodyFat'] ?? null),
            self::rounded($metric['bodyWater'] ?? null),
            self::grams($metric['muscleMass'] ?? null),
            self::grams($metric['boneMass'] ?? null),
        ));
    }

    /** Garmin sends 25.200000762939453 for 25.2: two decimals are kept, as in the database. */
    private static function rounded(mixed $value): ?float
    {
        $number = self::number($value);

        return $number === null || abs($number) >= 1000 ? null : round($number, 2);
    }

    private static function grams(mixed $value): ?int
    {
        $number = self::number($value);

        return $number === null || $number < 0 || $number > Weight::MAX_GRAMS ? null : (int) round($number);
    }

    private static function number(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }
}
