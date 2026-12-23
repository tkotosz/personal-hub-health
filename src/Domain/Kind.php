<?php

declare(strict_types=1);

namespace App\Domain;

/** What the hub follows in Garmin, each on its own: one that fails leaves the others alone. */
enum Kind: string
{
    case Weight = 'weight';
    case Sleep = 'sleep';
    case HeartRate = 'heart_rate';
    case Hrv = 'hrv';
    case Calories = 'calories';

    /** How the owner calls it. */
    public function label(): string
    {
        return match ($this) {
            self::Weight => 'weight',
            self::Sleep => 'sleep',
            self::HeartRate => 'heart rate',
            self::Hrv => 'heart rate variability',
            self::Calories => 'calories burned',
        };
    }
}
