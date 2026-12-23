<?php

declare(strict_types=1);

namespace App\Domain;

/** The heart rate of a day, in beats a minute: resting (when the watch could tell), the lowest and the highest. */
final readonly class HeartDay implements DayRecord
{
    private const int HIGHEST = 300;

    private function __construct(
        private Day $day,
        public ?int $resting,
        public int $lowest,
        public int $highest,
    ) {
    }

    public static function from(Day $day, ?int $resting, int $lowest, int $highest): self|InvalidValue
    {
        $isOne = $lowest > 0
            && $highest >= $lowest
            && $highest <= self::HIGHEST
            && ($resting === null || ($resting > 0 && $resting <= self::HIGHEST));

        return $isOne ? new self($day, $resting, $lowest, $highest) : new InvalidValue('heart rate');
    }

    public function day(): Day
    {
        return $this->day;
    }

    public function equals(DayRecord $other): bool
    {
        return $other instanceof self
            && $this->day->equals($other->day)
            && $this->resting === $other->resting
            && $this->lowest === $other->lowest
            && $this->highest === $other->highest;
    }
}
