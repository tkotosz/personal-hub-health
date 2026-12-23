<?php

declare(strict_types=1);

namespace App\Application\ShowBurned\Component;

use App\Application\ShowBurned\Data\BurnedQuery;
use App\Application\ShowBurned\ReadModel\BurnedCourse;
use App\Application\ShowBurned\ReadModel\BurnedOn;
use App\Domain\BurnedDay;
use App\Domain\BurnedDays;
use App\Domain\Day;
use App\Domain\Days;
use Psr\Clock\ClockInterface;

/**
 * Each day asked for, and what is usual in its week: the average of the days Garmin knows in the four full weeks
 * before that week, so it stays the same from Monday to Sunday. Today is not over, so it never counts in one.
 */
final readonly class ReadBurned
{
    private const int USUAL_DAYS = 28;
    /** Fewer days than this say too little of what is usual. */
    private const int DAYS_NEEDED = 7;

    public function __construct(private BurnedDays $store, private ClockInterface $clock)
    {
    }

    public function __invoke(BurnedQuery $query): BurnedCourse
    {
        $burned = [];
        $first = $query->from->monday()->plus(-self::USUAL_DAYS);
        foreach ($this->store->of(Days::between($first, $query->through)) as $day) {
            $burned[$day->day()->asString()] = $day;
        }
        $today = Day::of($this->clock->now());
        $over = array_filter($burned, static fn (BurnedDay $day): bool => $day->day()->isBefore($today));
        $usual = [];
        $days = [];
        for ($day = $query->from; !$query->through->isBefore($day); $day = $day->plus(1)) {
            $monday = $day->monday();
            if (!array_key_exists($monday->asString(), $usual)) {
                $usual[$monday->asString()] = self::usual($over, $monday);
            }
            $days[] = new BurnedOn($day, $burned[$day->asString()] ?? null, $usual[$monday->asString()]);
        }

        return new BurnedCourse($days);
    }

    /** @param array<string, BurnedDay> $over the days that are over */
    private static function usual(array $over, Day $monday): ?float
    {
        $weeks = Days::between($monday->plus(-self::USUAL_DAYS), $monday->plus(-1));
        $totals = [];
        foreach ($over as $day) {
            if ($weeks->include($day->day())) {
                $totals[] = $day->total;
            }
        }

        return count($totals) < self::DAYS_NEEDED ? null : array_sum($totals) / count($totals);
    }
}
