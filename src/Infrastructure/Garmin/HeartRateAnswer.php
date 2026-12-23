<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\DayAnswer;
use App\Domain\HeartDay;

/** Garmin's daily summaries, read for their heart rates: `data`, one a day, each with a `heartRate`. */
final readonly class HeartRateAnswer
{
    /** @return DayAnswer<HeartDay>|null null when these are no daily summaries */
    public static function read(mixed $answer): ?DayAnswer
    {
        if (!is_array($answer) || !is_array($answer['data'] ?? null)) {
            return null;
        }
        $days = [];
        $notUnderstood = 0;
        foreach ($answer['data'] as $summary) {
            $heartRate = is_array($summary) ? Value::object($summary, 'heartRate') : [];
            $resting = Value::int($heartRate, 'restingValue');
            $lowest = Value::int($heartRate, 'minValue');
            $highest = Value::int($heartRate, 'maxValue');
            if (is_array($summary) && $resting === null && $lowest === null && $highest === null) {
                continue; // a day without the watch
            }
            $day = is_array($summary) ? Value::day($summary) : null;
            $read = $day === null || $lowest === null || $highest === null
                ? null
                : HeartDay::from($day, $resting, $lowest, $highest);
            if ($read instanceof HeartDay) {
                $days[] = $read;
            } else {
                ++$notUnderstood;
            }
        }

        return new DayAnswer($days, $notUnderstood);
    }
}
