<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Days in a row, both ends included. Those Garmin is asked for end tomorrow: the time is in UTC, and where the
 * owner is it may be the next day already.
 */
final readonly class Days
{
    /** How far back a usual sync looks: a weigh-in corrected or deleted later than that is found by asking for all. */
    public const int RECENT = 30;

    private function __construct(public Day $from, public Day $to)
    {
    }

    public static function recent(DateTimeImmutable $now): self
    {
        return new self(Day::of($now->modify('-' . self::RECENT . ' days')), Day::of($now->modify('+1 day')));
    }

    /** From long before the first scale that could send its measurements. */
    public static function all(DateTimeImmutable $now): self
    {
        return new self(Day::of($now->setDate(2000, 1, 1)), Day::of($now->modify('+1 day')));
    }

    public static function between(Day $from, Day $to): self
    {
        return new self($from, $to);
    }

    /**
     * The same days in spans of at most so many, the newest first: how a history is read that is not given at once.
     *
     * @param positive-int $length
     * @return iterable<self>
     */
    public function spans(int $length): iterable
    {
        for ($to = $this->to; !$to->isBefore($this->from); $to = $from->plus(-1)) {
            $from = $to->plus(1 - $length);
            yield new self($from->isBefore($this->from) ? $this->from : $from, $to);
        }
    }

    public function include(Day $day): bool
    {
        return !$day->isBefore($this->from) && !$this->to->isBefore($day);
    }
}
