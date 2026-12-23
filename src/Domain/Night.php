<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

use function Safe\preg_match;

/**
 * A night's sleep. Its day is the one of waking up, where the owner was. The phases, the score and the heart
 * rate are there when the watch measured them: a night entered by hand has none.
 */
final readonly class Night implements DayRecord
{
    private const int LONGEST_SECONDS = 86_400;

    /**
     * @param string $bedtime the clock where the owner was, such as 23:10
     * @param string $wakeTime the same, such as 06:45
     */
    private function __construct(
        private Day $day,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $endedAt,
        public string $bedtime,
        public string $wakeTime,
        public int $asleepSeconds,
        public int $napSeconds,
        public ?SleepPhases $phases,
        public ?int $score,
        public ?int $averageHeartRate,
    ) {
    }

    /** More than no sleep and at most a day of it, ended after it started. */
    public static function from(
        Day $day,
        DateTimeImmutable $startedAt,
        DateTimeImmutable $endedAt,
        string $bedtime,
        string $wakeTime,
        int $asleepSeconds,
        int $napSeconds = 0,
        ?SleepPhases $phases = null,
        ?int $score = null,
        ?int $averageHeartRate = null,
    ): self|InvalidValue {
        $isOne = $startedAt < $endedAt
            && $asleepSeconds > 0
            && $asleepSeconds <= self::LONGEST_SECONDS
            && $napSeconds >= 0
            && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $bedtime) === 1
            && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $wakeTime) === 1;

        return $isOne ? new self(
            $day,
            $startedAt,
            $endedAt,
            $bedtime,
            $wakeTime,
            $asleepSeconds,
            $napSeconds,
            $phases,
            $score,
            $averageHeartRate,
        ) : new InvalidValue('night');
    }

    public function day(): Day
    {
        return $this->day;
    }

    public function equals(DayRecord $other): bool
    {
        return $other instanceof self
            && $this->day->equals($other->day)
            && $this->startedAt->getTimestamp() === $other->startedAt->getTimestamp()
            && $this->endedAt->getTimestamp() === $other->endedAt->getTimestamp()
            && $this->bedtime === $other->bedtime
            && $this->wakeTime === $other->wakeTime
            && $this->asleepSeconds === $other->asleepSeconds
            && $this->napSeconds === $other->napSeconds
            && $this->score === $other->score
            && $this->averageHeartRate === $other->averageHeartRate
            && ($this->phases === null || $other->phases === null
                ? $this->phases === $other->phases
                : $this->phases->equals($other->phases));
    }
}
