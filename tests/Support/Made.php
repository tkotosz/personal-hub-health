<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\BodyComposition;
use App\Domain\BurnedDay;
use App\Domain\Day;
use App\Domain\HeartDay;
use App\Domain\HrvNight;
use App\Domain\HrvStatus;
use App\Domain\InvalidValue;
use App\Domain\Night;
use App\Domain\Reading;
use App\Domain\SleepPhases;
use App\Domain\Weight;
use LogicException;
use Safe\DateTimeImmutable;

/** Valid records for the tests, made up. */
final readonly class Made
{
    public static function reading(string $time, int $grams, BodyComposition $body = new BodyComposition()): Reading
    {
        $at = new DateTimeImmutable($time);

        return new Reading($at, self::day($at->format('Y-m-d')), self::weight($grams), $body);
    }

    /** A night that ended at 06:30, an hour ahead of UTC. */
    public static function night(
        string $day,
        int $asleepSeconds = 27000,
        ?SleepPhases $phases = null,
        ?int $score = null,
        ?int $heartRate = null,
    ): Night {
        $end = new DateTimeImmutable("{$day}T05:30:00Z");
        $start = $end->modify('-8 hours');

        return self::valid(Night::from(
            self::day($day),
            $start,
            $end,
            '22:30',
            '06:30',
            $asleepSeconds,
            0,
            $phases,
            $score,
            $heartRate,
        ));
    }

    public static function heartDay(string $day, ?int $resting, int $lowest = 45, int $highest = 150): HeartDay
    {
        return self::valid(HeartDay::from(self::day($day), $resting, $lowest, $highest));
    }

    public static function burnedDay(string $day, int $total, int $active = 300): BurnedDay
    {
        return self::valid(BurnedDay::from(self::day($day), $total, $active));
    }

    public static function hrvNight(string $day, int $lastNight, ?HrvStatus $status = null): HrvNight
    {
        return self::valid($status === null
            ? HrvNight::from(self::day($day), $lastNight)
            : HrvNight::from(self::day($day), $lastNight, 52, 48, 66, $status));
    }

    /**
     * @template T of object
     * @param T|InvalidValue $made
     * @return T
     */
    private static function valid(object $made): object
    {
        return $made instanceof InvalidValue ? throw new LogicException("No valid $made->what") : $made;
    }

    public static function day(string $day): Day
    {
        $made = Day::from($day);

        return $made instanceof Day ? $made : throw new LogicException("$day is no day");
    }

    public static function weight(int $grams): Weight
    {
        $made = Weight::fromGrams($grams);

        return $made instanceof Weight ? $made : throw new LogicException("$grams g is no weight");
    }
}
