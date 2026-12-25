<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ReadModel\Trends;
use App\Domain\BodyComposition;
use App\Domain\Changes;
use App\Domain\Day;
use App\Domain\Days;
use App\Domain\Reading;
use App\Domain\WeighIn;
use App\Domain\WeighIns;
use App\Domain\Weight;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The weigh-ins in the service's PostgreSQL database (`migrations/001-health.sql`, `004-imported-weigh-ins.sql`).
 * Changes and their events (into the outbox table, through the same connection) are saved in one transaction.
 */
final readonly class PostgresWeighIns implements WeighIns, ListedWeighIns, Trends
{
    private const string VALUES = 'day, weight_grams, bmi, body_fat_percent, body_water_percent, muscle_mass_grams,'
        . ' bone_mass_grams';

    private Rows $rows;

    public function __construct(private PDO $pdo, private EventRecorder $events, private Transaction $transaction)
    {
        $this->rows = new Rows($pdo);
    }

    public function of(Days $days): array
    {
        return array_map(self::weighIn(...), $this->rows->read(
            'SELECT ' . self::columns()
                . ' FROM weigh_ins WHERE NOT imported AND day BETWEEN :from AND :to ORDER BY weigh_ins.measured_at',
            ['from' => $days->from->asString(), 'to' => $days->to->asString()],
        ));
    }

    public function apply(Changes $changes, bool $announce): void
    {
        $this->transaction->run(function () use ($changes, $announce): void {
            $add = $this->pdo->prepare(
                'INSERT INTO weigh_ins (id, measured_at, ' . self::VALUES . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            );
            foreach ($changes->added as $reading) {
                $id = Uuid7::at($reading->measuredAt);
                $add->execute([$id, Times::write($reading->measuredAt), ...self::values($reading)]);
                $this->announce($announce, 'health.weight.recorded', $id);
            }
            $change = $this->pdo->prepare(
                'UPDATE weigh_ins SET (' . self::VALUES . ') = (?, ?, ?, ?, ?, ?, ?) WHERE id = ?',
            );
            foreach ($changes->changed as $weighIn) {
                $change->execute([...self::values($weighIn->reading), $weighIn->id]);
                $this->announce($announce, 'health.weight.changed', $weighIn->id);
            }
            $remove = $this->pdo->prepare('DELETE FROM weigh_ins WHERE id = ?');
            foreach ($changes->removed as $weighIn) {
                $remove->execute([$weighIn->id]);
                $this->announce($announce, 'health.weight.removed', $weighIn->id);
            }
        }, 'The weigh-ins could not be saved');
    }

    public function page(WeighInsQuery $query): WeighInPage
    {
        [$within, $values] = self::within($query->from, $query->before);
        $rows = $this->rows->read(
            'SELECT ' . self::columns() . " FROM weigh_ins WHERE $within"
            . ($query->afterId === null ? '' : ' AND weigh_ins.measured_at <'
                . ' (SELECT last.measured_at FROM weigh_ins AS last WHERE last.id = CAST(:after AS uuid))')
            . ' ORDER BY weigh_ins.measured_at DESC LIMIT ' . ($query->first + 1),
            $query->afterId === null ? $values : [...$values, 'after' => $query->afterId],
        );
        $total = $this->rows->read("SELECT COUNT(*) AS total FROM weigh_ins WHERE $within", $values);

        return new WeighInPage(
            array_map(self::weighIn(...), array_slice($rows, 0, $query->first)),
            count($rows) > $query->first,
            Rows::int($total[0]['total'] ?? null) ?? 0,
        );
    }

    public function trend(TrendQuery $query): Trend
    {
        [$within, $values] = self::within($query->from, $query->before);

        return new Trend(array_map(self::period(...), $this->rows->read(
            'SELECT ' . PeriodUnit::firstDay($query->by) . ' AS starts_on, COUNT(*) AS count,'
            . ' AVG(weight_grams) AS average, MIN(weight_grams) AS lowest, MAX(weight_grams) AS highest,'
            . ' AVG(body_fat_percent) AS fat, AVG(muscle_mass_grams) AS muscle'
            . " FROM weigh_ins WHERE $within GROUP BY 1 ORDER BY 1",
            $values,
        )));
    }

    private function announce(bool $announce, string $type, string $id): void
    {
        if ($announce) {
            $this->events->record($type, $id, ['id' => $id]);
        }
    }

    /** @return array{string, array<string, ?string>} the condition, and its values */
    private static function within(?DateTimeImmutable $from, ?DateTimeImmutable $before): array
    {
        $conditions = ['TRUE'];
        $values = [];
        if ($from !== null) {
            $conditions[] = 'weigh_ins.measured_at >= :from';
            $values['from'] = Times::write($from);
        }
        if ($before !== null) {
            $conditions[] = 'weigh_ins.measured_at < :before';
            $values['before'] = Times::write($before);
        }

        return [implode(' AND ', $conditions), $values];
    }

    private static function columns(): string
    {
        return 'id, ' . Times::column('measured_at') . ', ' . self::VALUES;
    }

    /** @return list<string|int|float|null> in the order of VALUES */
    private static function values(Reading $reading): array
    {
        $body = $reading->composition;

        return [
            $reading->day->asString(),
            $reading->weight->grams(),
            $body->bmi,
            $body->bodyFatPercent,
            $body->bodyWaterPercent,
            $body->muscleMassGrams,
            $body->boneMassGrams,
        ];
    }

    /** @param array<array-key, mixed> $row */
    private static function weighIn(array $row): WeighIn
    {
        $id = $row['id'] ?? null;
        $at = Times::read($row['measured_at'] ?? null);
        $day = Day::from(is_string($row['day'] ?? null) ? $row['day'] : '');
        $weight = Weight::fromGrams(Rows::int($row['weight_grams'] ?? null) ?? 0);
        if (!is_string($id) || $id === '' || $at === null || !$day instanceof Day || !$weight instanceof Weight) {
            throw new RuntimeException('A stored weigh-in is not one');
        }

        return new WeighIn($id, new Reading($at, $day, $weight, new BodyComposition(
            Rows::float($row['bmi'] ?? null),
            Rows::float($row['body_fat_percent'] ?? null),
            Rows::float($row['body_water_percent'] ?? null),
            Rows::int($row['muscle_mass_grams'] ?? null),
            Rows::int($row['bone_mass_grams'] ?? null),
        )));
    }

    /** @param array<array-key, mixed> $row */
    private static function period(array $row): Period
    {
        return new Period(
            Rows::day($row['starts_on'] ?? null),
            max(1, Rows::int($row['count'] ?? null) ?? 1),
            Rows::float($row['average'] ?? null) ?? 0.0,
            Rows::int($row['lowest'] ?? null) ?? 0,
            Rows::int($row['highest'] ?? null) ?? 0,
            Rows::float($row['fat'] ?? null),
            Rows::float($row['muscle'] ?? null),
        );
    }
}
