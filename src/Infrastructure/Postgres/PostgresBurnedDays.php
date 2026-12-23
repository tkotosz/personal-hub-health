<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\BurnedDay;
use App\Domain\BurnedDays;
use App\Domain\DayChanges;
use App\Domain\Days;
use PDO;
use RuntimeException;

/** The calories burned on the days in the table `burned_days` (`migrations/003-calories-burned.sql`). */
final readonly class PostgresBurnedDays implements BurnedDays
{
    /** @var DayTable<BurnedDay> */
    private DayTable $table;

    public function __construct(PDO $pdo, Transaction $transaction)
    {
        $this->table = new DayTable(
            $pdo,
            $transaction,
            'burned_days',
            ['total', 'active'],
            static fn (BurnedDay $day): array => [$day->total, $day->active],
            self::day(...),
        );
    }

    public function of(Days $days): array
    {
        return $this->table->of($days, 'day, total, active');
    }

    public function apply(DayChanges $changes, bool $announce): void
    {
        $this->table->apply($changes, static function (): void {
        });
    }

    /** @param array<array-key, mixed> $row */
    private static function day(array $row): BurnedDay
    {
        $day = BurnedDay::from(
            Rows::day($row['day'] ?? null),
            Rows::int($row['total'] ?? null) ?? 0,
            Rows::int($row['active'] ?? null) ?? 0,
        );

        return $day instanceof BurnedDay ? $day : throw new RuntimeException('Stored calories burned are none');
    }
}
