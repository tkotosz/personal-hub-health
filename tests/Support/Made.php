<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\BodyComposition;
use App\Domain\Day;
use App\Domain\Reading;
use App\Domain\Weight;
use LogicException;
use Safe\DateTimeImmutable;

/** Valid readings for the tests, made up. */
final readonly class Made
{
    public static function reading(string $time, int $grams, BodyComposition $body = new BodyComposition()): Reading
    {
        $at = new DateTimeImmutable($time);

        return new Reading($at, self::day($at->format('Y-m-d')), self::weight($grams), $body);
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
