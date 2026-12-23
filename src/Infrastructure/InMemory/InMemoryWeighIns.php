<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ReadModel\Trends;
use App\Domain\Changes;
use App\Domain\Day;
use App\Domain\Days;
use App\Domain\WeighIn;
use App\Domain\WeighIns;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The weigh-ins in memory, for the tests. The events a real store records are only listed (`announced`). */
final class InMemoryWeighIns implements WeighIns, ListedWeighIns, Trends
{
    /** @var array<string, WeighIn> by id */
    private array $weighIns = [];

    /** @var list<string> the event types the real store would have recorded */
    public array $announced = [];

    public function of(Days $days): array
    {
        return array_values(array_filter(
            $this->sorted(),
            static fn (WeighIn $w): bool => $days->include($w->reading->day),
        ));
    }

    public function apply(Changes $changes, bool $announce): void
    {
        $announced = [];
        foreach ($changes->added as $reading) {
            $weighIn = new WeighIn(Uuid7::at($reading->measuredAt), $reading);
            $this->weighIns[$weighIn->id] = $weighIn;
            $announced[] = 'health.weight.recorded';
        }
        foreach ($changes->changed as $weighIn) {
            $this->weighIns[$weighIn->id] = $weighIn;
            $announced[] = 'health.weight.changed';
        }
        foreach ($changes->removed as $weighIn) {
            unset($this->weighIns[$weighIn->id]);
            $announced[] = 'health.weight.removed';
        }
        if ($announce) {
            $this->announced = [...$this->announced, ...$announced];
        }
    }

    public function page(WeighInsQuery $query): WeighInPage
    {
        $found = array_reverse($this->within($query->from, $query->before));
        $after = $query->afterId === null ? null : $this->weighIns[$query->afterId] ?? null;
        $rest = $query->afterId === null ? $found : array_values(array_filter(
            $found,
            static fn (WeighIn $w): bool => $after !== null
                && $w->reading->measuredAt < $after->reading->measuredAt,
        ));

        return new WeighInPage(array_slice($rest, 0, $query->first), count($rest) > $query->first, count($found));
    }

    public function trend(TrendQuery $query): Trend
    {
        $byPeriod = [];
        foreach ($this->within($query->from, $query->before) as $weighIn) {
            $byPeriod[self::firstDay($weighIn->reading->day, $query->by)][] = $weighIn;
        }
        $periods = [];
        foreach ($byPeriod as $firstDay => $weighIns) {
            $periods[] = self::period($firstDay, $weighIns);
        }

        return new Trend($periods);
    }

    /** @return list<WeighIn> the oldest first */
    private function sorted(): array
    {
        $weighIns = array_values($this->weighIns);
        usort($weighIns, static fn (WeighIn $a, WeighIn $b) => $a->reading->measuredAt <=> $b->reading->measuredAt);

        return $weighIns;
    }

    /** @return list<WeighIn> the oldest first */
    private function within(?DateTimeImmutable $from, ?DateTimeImmutable $before): array
    {
        return array_values(array_filter($this->sorted(), static fn (WeighIn $w): bool
            => ($from === null || $w->reading->measuredAt >= $from)
            && ($before === null || $w->reading->measuredAt < $before)));
    }

    private static function firstDay(Day $day, PeriodLength $by): string
    {
        $date = new SafeDateTimeImmutable($day->asString());

        return match ($by) {
            PeriodLength::Day => $day->asString(),
            PeriodLength::Week => $date->modify('-' . ((int) $date->format('N') - 1) . ' days')->format('Y-m-d'),
            PeriodLength::Month => $date->format('Y-m-01'),
        };
    }

    /** @param non-empty-list<WeighIn> $weighIns */
    private static function period(string $firstDay, array $weighIns): Period
    {
        $startsOn = Day::from($firstDay);
        if (!$startsOn instanceof Day) {
            throw new RuntimeException("$firstDay is no day");
        }
        $grams = array_map(static fn (WeighIn $w): int => $w->reading->weight->grams(), $weighIns);
        $composition = static fn (WeighIn $w) => $w->reading->composition;

        return new Period(
            $startsOn,
            count($weighIns),
            array_sum($grams) / count($grams),
            min($grams),
            max($grams),
            self::average(array_map(static fn (WeighIn $w) => $composition($w)->bodyFatPercent, $weighIns)),
            self::average(array_map(static fn (WeighIn $w) => $composition($w)->muscleMassGrams, $weighIns)),
        );
    }

    /** @param list<int|float|null> $values */
    private static function average(array $values): ?float
    {
        $known = array_filter($values, static fn (int|float|null $v): bool => $v !== null);

        return $known === [] ? null : array_sum($known) / count($known);
    }
}
