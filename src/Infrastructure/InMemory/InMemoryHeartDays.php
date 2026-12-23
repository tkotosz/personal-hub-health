<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ReadModel\HeartDayPage;
use App\Application\ListHeartDays\ReadModel\ListedHeartDay;
use App\Application\ListHeartDays\ReadModel\ListedHeartDays;
use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartPeriod;
use App\Application\ShowHeartTrend\ReadModel\HeartTrend;
use App\Application\ShowHeartTrend\ReadModel\HeartTrends;
use App\Domain\DayChanges;
use App\Domain\Days;
use App\Domain\HeartDay;
use App\Domain\HeartDays;

/** The heart rates of the days in memory, for the tests, read with the variability of their nights. */
final class InMemoryHeartDays implements HeartDays, ListedHeartDays, HeartTrends
{
    /** @var DayMemory<HeartDay> */
    private readonly DayMemory $days;

    public function __construct(private readonly InMemoryHrvNights $hrvNights)
    {
        $this->days = new DayMemory();
    }

    public function of(Days $days): array
    {
        return $this->days->of($days);
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->days->apply($changes);
    }

    public function heartDayPage(HeartDaysQuery $query): HeartDayPage
    {
        $found = array_reverse($this->days->within($query->from, $query->before));
        $rest = array_values(array_filter(
            $found,
            static fn (HeartDay $day): bool => $query->after === null || $day->day()->isBefore($query->after),
        ));

        return new HeartDayPage(
            array_map(
                fn (HeartDay $day): ListedHeartDay => new ListedHeartDay($day, $this->hrvNights->on($day->day())),
                array_slice($rest, 0, $query->first),
            ),
            count($rest) > $query->first,
            count($found),
        );
    }

    public function heartTrend(HeartTrendQuery $query): HeartTrend
    {
        $byPeriod = [];
        foreach ($this->days->within($query->from, $query->before) as $day) {
            $byPeriod[Periods::firstDay($day->day(), $query->by)][] = $day;
        }
        $periods = [];
        foreach ($byPeriod as $firstDay => $days) {
            $resting = array_values(array_filter(
                array_map(static fn (HeartDay $d): ?int => $d->resting, $days),
                static fn (?int $r): bool => $r !== null,
            ));
            $periods[] = new HeartPeriod(
                Periods::day($firstDay),
                count($days),
                Periods::average($resting),
                $resting === [] ? null : min($resting),
                $resting === [] ? null : max($resting),
                Periods::average(array_map(
                    fn (HeartDay $d): ?int => $this->hrvNights->on($d->day())?->lastNight,
                    $days,
                )),
            );
        }

        return new HeartTrend($periods);
    }
}
