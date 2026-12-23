<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\DayAnswer;
use App\Domain\Night;
use App\Domain\SleepPhases;

/**
 * Garmin's answer about sleep, read: a list with a night for each day (`calendarDate`, the day of waking up),
 * one without any values for a day without one.
 */
final readonly class SleepAnswer
{
    /** @return DayAnswer<Night>|null null when this is no answer about sleep */
    public static function read(mixed $answer): ?DayAnswer
    {
        if (!is_array($answer) || !array_is_list($answer)) {
            return null;
        }
        $nights = [];
        $notUnderstood = 0;
        foreach ($answer as $night) {
            if (is_array($night) && !self::hasOne($night)) {
                continue;
            }
            $read = is_array($night) ? self::night($night) : null;
            if ($read === null) {
                ++$notUnderstood;
            } else {
                $nights[] = $read;
            }
        }

        return new DayAnswer($nights, $notUnderstood);
    }

    /**
     * An answer that does not know the field at all is not one of a day without a night: it is not understood.
     *
     * @param array<array-key, mixed> $night
     */
    private static function hasOne(array $night): bool
    {
        return !array_key_exists('sleepTimeSeconds', $night) || !in_array($night['sleepTimeSeconds'], [null, 0], true);
    }

    /** @param array<array-key, mixed> $night */
    private static function night(array $night): ?Night
    {
        $day = Value::day($night);
        $startedAt = Value::time($night, 'sleepStartTimestampGMT');
        $endedAt = Value::time($night, 'sleepEndTimestampGMT');
        $asleep = Value::int($night, 'sleepTimeSeconds');
        if ($day === null || $startedAt === null || $endedAt === null || $asleep === null) {
            return null;
        }
        $read = Night::from(
            $day,
            $startedAt,
            $endedAt,
            Value::time($night, 'sleepStartTimestampLocal')?->format('H:i') ?? '',
            Value::time($night, 'sleepEndTimestampLocal')?->format('H:i') ?? '',
            $asleep,
            Value::int($night, 'napTimeSeconds') ?? 0,
            self::phases($night),
            Value::int(Value::object(Value::object($night, 'sleepScores'), 'overall'), 'value'),
            Value::int($night, 'avgHeartRate'),
        );

        return $read instanceof Night ? $read : null;
    }

    /** @param array<array-key, mixed> $night */
    private static function phases(array $night): ?SleepPhases
    {
        $deep = Value::int($night, 'deepSleepSeconds');
        $light = Value::int($night, 'lightSleepSeconds');
        $rem = Value::int($night, 'remSleepSeconds');
        $awake = Value::int($night, 'awakeSleepSeconds');

        return $deep === null || $light === null || $rem === null || $awake === null
            ? null
            : new SleepPhases($deep, $light, $rem, $awake);
    }
}
