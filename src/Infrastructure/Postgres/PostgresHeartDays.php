<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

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
use PDO;
use RuntimeException;

/**
 * The heart rates of the days in the table `heart_days` (`migrations/002-sleep-and-heart.sql`), read with the
 * heart rate variability of their nights (`hrv_nights`).
 */
final readonly class PostgresHeartDays implements HeartDays, ListedHeartDays, HeartTrends
{
    private const array COLUMNS = ['resting', 'lowest', 'highest'];

    /** @var DayTable<HeartDay> */
    private DayTable $table;
    private Rows $rows;

    public function __construct(PDO $pdo, Transaction $transaction)
    {
        $this->rows = new Rows($pdo);
        $this->table = new DayTable(
            $pdo,
            $transaction,
            'heart_days',
            self::COLUMNS,
            static fn (HeartDay $day): array => [$day->resting, $day->lowest, $day->highest],
            self::day(...),
        );
    }

    public function of(Days $days): array
    {
        return $this->table->of($days, 'day, ' . implode(', ', self::COLUMNS));
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->table->apply($changes, static function (): void {
        });
    }

    public function heartDayPage(HeartDaysQuery $query): HeartDayPage
    {
        [$within, $values] = Rows::within($query->from, $query->before);
        $rows = $this->rows->read(
            'SELECT day, ' . implode(', ', [...self::COLUMNS, ...PostgresHrvNights::COLUMNS])
            . " FROM heart_days LEFT JOIN hrv_nights USING (day) WHERE $within"
            . ($query->after === null ? '' : ' AND day < CAST(:after AS date)')
            . ' ORDER BY day DESC LIMIT ' . ($query->first + 1),
            $query->after === null ? $values : [...$values, 'after' => $query->after->asString()],
        );

        return new HeartDayPage(
            array_map(static fn (array $row): ListedHeartDay => new ListedHeartDay(
                self::day($row),
                ($row['last_night'] ?? null) === null ? null : PostgresHrvNights::night($row),
            ), array_slice($rows, 0, $query->first)),
            count($rows) > $query->first,
            $this->table->count($query->from, $query->before),
        );
    }

    public function heartTrend(HeartTrendQuery $query): HeartTrend
    {
        [$within, $values] = Rows::within($query->from, $query->before);

        return new HeartTrend(array_map(static fn (array $row): HeartPeriod => new HeartPeriod(
            Rows::day($row['starts_on'] ?? null),
            max(1, Rows::int($row['count'] ?? null) ?? 1),
            Rows::float($row['average'] ?? null),
            Rows::int($row['lowest'] ?? null),
            Rows::int($row['highest'] ?? null),
            Rows::float($row['hrv'] ?? null),
        ), $this->rows->read(
            'SELECT ' . PeriodUnit::firstDay($query->by) . ' AS starts_on, COUNT(*) AS count,'
            . ' AVG(resting) AS average, MIN(resting) AS lowest, MAX(resting) AS highest, AVG(last_night) AS hrv'
            . " FROM heart_days LEFT JOIN hrv_nights USING (day) WHERE $within GROUP BY 1 ORDER BY 1",
            $values,
        )));
    }

    /** @param array<array-key, mixed> $row */
    private static function day(array $row): HeartDay
    {
        $day = HeartDay::from(
            Rows::day($row['day'] ?? null),
            Rows::int($row['resting'] ?? null),
            Rows::int($row['lowest'] ?? null) ?? 0,
            Rows::int($row['highest'] ?? null) ?? 0,
        );

        return $day instanceof HeartDay ? $day : throw new RuntimeException('A stored heart rate is not one');
    }
}
