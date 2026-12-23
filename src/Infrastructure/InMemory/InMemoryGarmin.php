<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\BurnedDay;
use App\Domain\DayAnswer;
use App\Domain\DayRecord;
use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\GarminProblem;
use App\Domain\HeartDay;
use App\Domain\HrvNight;
use App\Domain\Kind;
use App\Domain\Night;
use App\Domain\Reading;
use App\Domain\Readings;

/** A Garmin account in memory, for the tests: what it has, or the problem it answers with. */
final class InMemoryGarmin implements Garmin
{
    /** @var array<string, Reading> by time */
    public array $readings = [];
    /** @var array<string, Night> by day */
    public array $nights = [];
    /** @var array<string, HeartDay> by day */
    public array $heartDays = [];
    /** @var array<string, HrvNight> by day */
    public array $hrvNights = [];
    /** @var array<string, BurnedDay> by day */
    public array $burnedDays = [];
    public int $notUnderstood = 0;
    public ?GarminProblem $problem = null;
    /** @var array<string, GarminProblem> with one kind only, by the kind's value */
    public array $problems = [];

    /** @var list<Kind> what it was asked for */
    public array $askedFor = [];

    public function readings(Days $days): Readings|GarminProblem
    {
        return $this->problemWith(Kind::Weight) ?? new Readings(
            array_values(array_filter($this->readings, static fn (Reading $r): bool => $days->include($r->day))),
            $this->notUnderstood,
        );
    }

    public function nights(Days $days): DayAnswer|GarminProblem
    {
        return $this->problemWith(Kind::Sleep) ?? self::answer($this->nights, $days);
    }

    public function heartDays(Days $days): DayAnswer|GarminProblem
    {
        return $this->problemWith(Kind::HeartRate) ?? self::answer($this->heartDays, $days);
    }

    public function hrvNights(Days $days): DayAnswer|GarminProblem
    {
        return $this->problemWith(Kind::Hrv) ?? self::answer($this->hrvNights, $days);
    }

    public function burnedDays(Days $days): DayAnswer|GarminProblem
    {
        return $this->problemWith(Kind::Calories) ?? self::answer($this->burnedDays, $days);
    }

    private function problemWith(Kind $kind): ?GarminProblem
    {
        $this->askedFor[] = $kind;

        return $this->problem ?? $this->problems[$kind->value] ?? null;
    }

    /**
     * @template T of DayRecord
     * @param array<string, T> $records
     * @return DayAnswer<T>
     */
    private static function answer(array $records, Days $days): DayAnswer
    {
        return new DayAnswer(array_values(array_filter(
            $records,
            static fn (DayRecord $record): bool => $days->include($record->day()),
        )));
    }
}
