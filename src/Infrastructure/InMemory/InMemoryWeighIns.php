<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ReadModel\Trends;
use App\Domain\Changes;
use App\Domain\Days;
use App\Domain\Reading;
use App\Domain\WeighIn;
use App\Domain\WeighIns;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/** The weigh-ins in memory, for the tests. The events a real store records are only listed (`announced`). */
final class InMemoryWeighIns implements WeighIns, ListedWeighIns, Trends
{
    /** @var array<string, WeighIn> by id */
    private array $weighIns = [];

    /** @var array<string, true> the ids of those that did not come from Garmin */
    private array $imported = [];

    /** @var list<string> the event types the real store would have recorded */
    public array $announced = [];

    /** What an import does to the real store: a weigh-in that did not come from Garmin. */
    public function import(Reading $reading): void
    {
        $weighIn = new WeighIn(Uuid7::at($reading->measuredAt), $reading);
        $this->weighIns[$weighIn->id] = $weighIn;
        $this->imported[$weighIn->id] = true;
    }

    public function of(Days $days): array
    {
        return array_values(array_filter(
            $this->sorted(),
            fn (WeighIn $w): bool => $days->include($w->reading->day) && !isset($this->imported[$w->id]),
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
            $byPeriod[Periods::firstDay($weighIn->reading->day, $query->by)][] = $weighIn;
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

    /** @param non-empty-list<WeighIn> $weighIns */
    private static function period(string $firstDay, array $weighIns): Period
    {
        $grams = array_map(static fn (WeighIn $w): int => $w->reading->weight->grams(), $weighIns);
        $composition = static fn (WeighIn $w) => $w->reading->composition;

        return new Period(
            Periods::day($firstDay),
            count($weighIns),
            array_sum($grams) / count($grams),
            min($grams),
            max($grams),
            Periods::average(array_map(static fn (WeighIn $w) => $composition($w)->bodyFatPercent, $weighIns)),
            Periods::average(array_map(static fn (WeighIn $w) => $composition($w)->muscleMassGrams, $weighIns)),
        );
    }
}
