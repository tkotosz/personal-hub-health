<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\DayChanges;
use App\Domain\Days;
use App\Domain\HrvNight;
use App\Domain\HrvNights;
use App\Domain\HrvStatus;
use PDO;
use RuntimeException;

/** The heart rate variability of the nights in the table `hrv_nights` (`migrations/002-sleep-and-heart.sql`). */
final readonly class PostgresHrvNights implements HrvNights
{
    public const array COLUMNS = ['last_night', 'weekly', 'usual_from', 'usual_to', 'status'];

    /** @var DayTable<HrvNight> */
    private DayTable $table;

    public function __construct(PDO $pdo, Transaction $transaction)
    {
        $this->table = new DayTable(
            $pdo,
            $transaction,
            'hrv_nights',
            self::COLUMNS,
            static fn (HrvNight $night): array => [
                $night->lastNight,
                $night->weekly,
                $night->usualFrom,
                $night->usualTo,
                $night->status?->value,
            ],
            self::night(...),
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

    /** @param array<array-key, mixed> $row */
    public static function night(array $row): HrvNight
    {
        $status = $row['status'] ?? null;
        $night = HrvNight::from(
            Rows::day($row['day'] ?? null),
            Rows::int($row['last_night'] ?? null) ?? 0,
            Rows::int($row['weekly'] ?? null),
            Rows::int($row['usual_from'] ?? null),
            Rows::int($row['usual_to'] ?? null),
            is_string($status) ? HrvStatus::tryFrom($status) : null,
        );

        return $night instanceof HrvNight ? $night : throw new RuntimeException('A stored variability is not one');
    }
}
