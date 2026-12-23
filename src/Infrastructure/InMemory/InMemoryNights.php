<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ReadModel\ListedNights;
use App\Application\ListNights\ReadModel\NightPage;
use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepPeriod;
use App\Application\ShowSleepTrend\ReadModel\SleepTrend;
use App\Application\ShowSleepTrend\ReadModel\SleepTrends;
use App\Domain\DayChanges;
use App\Domain\Days;
use App\Domain\Night;
use App\Domain\Nights;

/** The nights in memory, for the tests. The days a real store records an event for are only listed (`announced`). */
final class InMemoryNights implements Nights, ListedNights, SleepTrends
{
    /** @var DayMemory<Night> */
    private readonly DayMemory $nights;

    /** @var list<string> */
    public array $announced = [];

    public function __construct()
    {
        $this->nights = new DayMemory();
    }

    public function of(Days $days): array
    {
        return $this->nights->of($days);
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->nights->apply($changes);
        foreach ($announce ? $changes->added : [] as $night) {
            $this->announced[] = $night->day()->asString();
        }
    }

    public function nightPage(NightsQuery $query): NightPage
    {
        $found = array_reverse($this->nights->within($query->from, $query->before));
        $rest = array_values(array_filter(
            $found,
            static fn (Night $night): bool => $query->after === null || $night->day()->isBefore($query->after),
        ));

        return new NightPage(array_slice($rest, 0, $query->first), count($rest) > $query->first, count($found));
    }

    public function sleepTrend(SleepTrendQuery $query): SleepTrend
    {
        $byPeriod = [];
        foreach ($this->nights->within($query->from, $query->before) as $night) {
            $byPeriod[Periods::firstDay($night->day(), $query->by)][] = $night;
        }
        $periods = [];
        foreach ($byPeriod as $firstDay => $nights) {
            $periods[] = self::period($firstDay, $nights);
        }

        return new SleepTrend($periods);
    }

    /** @param non-empty-list<Night> $nights */
    private static function period(string $firstDay, array $nights): SleepPeriod
    {
        $asleep = array_map(static fn (Night $n): int => $n->asleepSeconds, $nights);

        return new SleepPeriod(
            Periods::day($firstDay),
            count($nights),
            array_sum($asleep) / count($asleep),
            min($asleep),
            max($asleep),
            Periods::average(array_map(static fn (Night $n) => $n->phases?->deepSeconds, $nights)),
            Periods::average(array_map(static fn (Night $n) => $n->phases?->lightSeconds, $nights)),
            Periods::average(array_map(static fn (Night $n) => $n->phases?->remSeconds, $nights)),
            Periods::average(array_map(static fn (Night $n) => $n->phases?->awakeSeconds, $nights)),
            Periods::average(array_map(static fn (Night $n) => $n->score, $nights)),
            Periods::average(array_map(static fn (Night $n) => $n->averageHeartRate, $nights)),
        );
    }
}
