<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\DayAnswer;
use App\Domain\HrvNight;
use App\Domain\HrvStatus;

/** Garmin's answer about heart rate variability, read: `hrvSummaries`, one a night; nothing at all when it has none. */
final readonly class HrvAnswer
{
    /** @return DayAnswer<HrvNight>|null null when this is no answer about it */
    public static function read(mixed $answer): ?DayAnswer
    {
        if ($answer === null) {
            return new DayAnswer([]);
        }
        if (!is_array($answer) || !is_array($answer['hrvSummaries'] ?? null)) {
            return null;
        }
        $nights = [];
        $notUnderstood = 0;
        foreach ($answer['hrvSummaries'] as $summary) {
            if (is_array($summary) && array_key_exists('lastNightAvg', $summary) && $summary['lastNightAvg'] === null) {
                continue; // a night without a measurement: only the week's average is there
            }
            $read = is_array($summary) ? self::night($summary) : null;
            if ($read === null) {
                ++$notUnderstood;
            } else {
                $nights[] = $read;
            }
        }

        return new DayAnswer($nights, $notUnderstood);
    }

    /** @param array<array-key, mixed> $summary */
    private static function night(array $summary): ?HrvNight
    {
        $day = Value::day($summary);
        $lastNight = Value::int($summary, 'lastNightAvg');
        if ($day === null || $lastNight === null) {
            return null;
        }
        $baseline = Value::object($summary, 'baseline');
        $status = $summary['status'] ?? null;
        $read = HrvNight::from(
            $day,
            $lastNight,
            Value::int($summary, 'weeklyAvg'),
            Value::int($baseline, 'balancedLow'),
            Value::int($baseline, 'balancedUpper'),
            // NONE while Garmin gets to know the owner, and whatever it may think of later
            is_string($status) ? HrvStatus::tryFrom($status) : null,
        );

        return $read instanceof HrvNight ? $read : null;
    }
}
