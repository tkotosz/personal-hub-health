<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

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
use App\Domain\SleepPhases;
use PDO;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/** The nights in the table `nights` (`migrations/002-sleep-and-heart.sql`), a new one's event saved with it. */
final readonly class PostgresNights implements Nights, ListedNights, SleepTrends
{
    private const array COLUMNS = [
        'started_at', 'ended_at', 'bedtime', 'wake_time', 'asleep_seconds', 'nap_seconds', 'deep_seconds',
        'light_seconds', 'rem_seconds', 'awake_seconds', 'score', 'average_heart_rate',
    ];

    /** @var DayTable<Night> */
    private DayTable $table;
    private Rows $rows;

    public function __construct(PDO $pdo, private EventRecorder $events, Transaction $transaction)
    {
        $this->rows = new Rows($pdo);
        $this->table = new DayTable(
            $pdo,
            $transaction,
            'nights',
            self::COLUMNS,
            self::values(...),
            self::night(...),
        );
    }

    public function of(Days $days): array
    {
        return $this->table->of($days, self::selected());
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->table->apply($changes, function (Night $night) use ($announce): void {
            if ($announce) {
                $id = $night->day()->asString();
                $this->events->record('health.night.recorded', $id, ['id' => $id]);
            }
        });
    }

    public function nightPage(NightsQuery $query): NightPage
    {
        [$within, $values] = Rows::within($query->from, $query->before);
        $rows = $this->rows->read(
            'SELECT ' . self::selected() . " FROM nights WHERE $within"
            . ($query->after === null ? '' : ' AND day < CAST(:after AS date)')
            . ' ORDER BY day DESC LIMIT ' . ($query->first + 1),
            $query->after === null ? $values : [...$values, 'after' => $query->after->asString()],
        );

        return new NightPage(
            array_map(self::night(...), array_slice($rows, 0, $query->first)),
            count($rows) > $query->first,
            $this->table->count($query->from, $query->before),
        );
    }

    public function sleepTrend(SleepTrendQuery $query): SleepTrend
    {
        [$within, $values] = Rows::within($query->from, $query->before);

        return new SleepTrend(array_map(self::period(...), $this->rows->read(
            'SELECT ' . PeriodUnit::firstDay($query->by) . ' AS starts_on, COUNT(*) AS count,'
            . ' AVG(asleep_seconds) AS average, MIN(asleep_seconds) AS shortest, MAX(asleep_seconds) AS longest,'
            . ' AVG(deep_seconds) AS deep, AVG(light_seconds) AS light, AVG(rem_seconds) AS rem,'
            . ' AVG(awake_seconds) AS awake, AVG(score) AS score, AVG(average_heart_rate) AS heart_rate'
            . " FROM nights WHERE $within GROUP BY 1 ORDER BY 1",
            $values,
        )));
    }

    private static function selected(): string
    {
        return 'day, ' . Times::column('started_at') . ', ' . Times::column('ended_at') . ', '
            . implode(', ', array_slice(self::COLUMNS, 2));
    }

    /** @return list<string|int|null> in the order of COLUMNS */
    private static function values(Night $night): array
    {
        return [
            Times::write($night->startedAt),
            Times::write($night->endedAt),
            $night->bedtime,
            $night->wakeTime,
            $night->asleepSeconds,
            $night->napSeconds,
            $night->phases?->deepSeconds,
            $night->phases?->lightSeconds,
            $night->phases?->remSeconds,
            $night->phases?->awakeSeconds,
            $night->score,
            $night->averageHeartRate,
        ];
    }

    /** @param array<array-key, mixed> $row */
    private static function night(array $row): Night
    {
        $startedAt = Times::read($row['started_at'] ?? null);
        $endedAt = Times::read($row['ended_at'] ?? null);
        $bedtime = $row['bedtime'] ?? null;
        $wakeTime = $row['wake_time'] ?? null;
        $deep = Rows::int($row['deep_seconds'] ?? null);
        $light = Rows::int($row['light_seconds'] ?? null);
        $rem = Rows::int($row['rem_seconds'] ?? null);
        $awake = Rows::int($row['awake_seconds'] ?? null);
        $night = $startedAt === null || $endedAt === null ? null : Night::from(
            Rows::day($row['day'] ?? null),
            $startedAt,
            $endedAt,
            is_string($bedtime) ? $bedtime : '',
            is_string($wakeTime) ? $wakeTime : '',
            Rows::int($row['asleep_seconds'] ?? null) ?? 0,
            Rows::int($row['nap_seconds'] ?? null) ?? 0,
            $deep === null || $light === null || $rem === null || $awake === null
                ? null
                : new SleepPhases($deep, $light, $rem, $awake),
            Rows::int($row['score'] ?? null),
            Rows::int($row['average_heart_rate'] ?? null),
        );

        return $night instanceof Night ? $night : throw new RuntimeException('A stored night is not one');
    }

    /** @param array<array-key, mixed> $row */
    private static function period(array $row): SleepPeriod
    {
        return new SleepPeriod(
            Rows::day($row['starts_on'] ?? null),
            max(1, Rows::int($row['count'] ?? null) ?? 1),
            Rows::float($row['average'] ?? null) ?? 0.0,
            Rows::int($row['shortest'] ?? null) ?? 0,
            Rows::int($row['longest'] ?? null) ?? 0,
            Rows::float($row['deep'] ?? null),
            Rows::float($row['light'] ?? null),
            Rows::float($row['rem'] ?? null),
            Rows::float($row['awake'] ?? null),
            Rows::float($row['score'] ?? null),
            Rows::float($row['heart_rate'] ?? null),
        );
    }
}
