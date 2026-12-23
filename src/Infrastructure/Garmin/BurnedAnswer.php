<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\BurnedDay;
use App\Domain\DayAnswer;

/** Garmin's daily summaries, read for the calories burned: `data`, one a day, each with its `calories`. */
final readonly class BurnedAnswer
{
    /** @return DayAnswer<BurnedDay>|null null when these are no daily summaries */
    public static function read(mixed $answer): ?DayAnswer
    {
        if (!is_array($answer) || !is_array($answer['data'] ?? null)) {
            return null;
        }
        $days = [];
        $notUnderstood = 0;
        foreach ($answer['data'] as $summary) {
            $calories = is_array($summary) ? Value::object($summary, 'calories') : [];
            if (is_array($summary) && Value::int($calories, 'burnedResting') === null) {
                continue; // a day without the watch, or an old one: its total has only the activities
            }
            $day = is_array($summary) ? Value::day($summary) : null;
            $total = Value::int($calories, 'burnedTotal');
            $active = Value::int($calories, 'burnedActive');
            $read = $day === null || $total === null ? null : BurnedDay::from($day, $total, $active ?? 0);
            if ($read instanceof BurnedDay) {
                $days[] = $read;
            } else {
                ++$notUnderstood;
            }
        }

        return new DayAnswer($days, $notUnderstood);
    }
}
