<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The heart rate variability of a night, in milliseconds, on the day of waking up: that night's average, the
 * last week's, and the owner's usual range with how the week compares to it (once Garmin knows enough nights).
 */
final readonly class HrvNight implements DayRecord
{
    private function __construct(
        private Day $day,
        public int $lastNight,
        public ?int $weekly,
        public ?int $usualFrom,
        public ?int $usualTo,
        public ?HrvStatus $status,
    ) {
    }

    public static function from(
        Day $day,
        int $lastNight,
        ?int $weekly = null,
        ?int $usualFrom = null,
        ?int $usualTo = null,
        ?HrvStatus $status = null,
    ): self|InvalidValue {
        return $lastNight > 0
            ? new self($day, $lastNight, $weekly, $usualFrom, $usualTo, $status)
            : new InvalidValue('heart rate variability');
    }

    public function day(): Day
    {
        return $this->day;
    }

    public function equals(DayRecord $other): bool
    {
        return $other instanceof self
            && $this->day->equals($other->day)
            && $this->lastNight === $other->lastNight
            && $this->weekly === $other->weekly
            && $this->usualFrom === $other->usualFrom
            && $this->usualTo === $other->usualTo
            && $this->status === $other->status;
    }
}
