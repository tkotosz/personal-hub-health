<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Day;
use App\Domain\DayChanges;
use App\Domain\DayRecord;
use App\Domain\Days;
use Closure;
use PDO;
use RuntimeException;

/**
 * A table with one row a day (`day`, its key), for one kind of record: what the three of them do alike.
 *
 * @template T of DayRecord
 */
final readonly class DayTable
{
    /**
     * @param list<string> $columns those beside `day`
     * @param Closure(T): list<string|int|null> $values in the order of the columns
     * @param Closure(array<array-key, mixed>): T $record
     */
    public function __construct(
        private PDO $pdo,
        private Transaction $transaction,
        private string $table,
        private array $columns,
        private Closure $values,
        private Closure $record,
    ) {
    }

    /**
     * @param string $selected the columns, as a query names them
     * @return list<T> the oldest first
     */
    public function of(Days $days, string $selected): array
    {
        return array_map($this->record, new Rows($this->pdo)->read(
            "SELECT $selected FROM $this->table WHERE day BETWEEN :from AND :to ORDER BY day",
            ['from' => $days->from->asString(), 'to' => $days->to->asString()],
        ));
    }

    /**
     * @param DayChanges<T> $changes
     * @param Closure(T): void $added done for each new one, in the same transaction
     * @throws RuntimeException nothing was saved
     */
    public function apply(DayChanges $changes, Closure $added): void
    {
        $this->transaction->run(function () use ($changes, $added): void {
            $names = implode(', ', $this->columns);
            $marks = implode(', ', array_fill(0, count($this->columns), '?'));
            $add = $this->pdo->prepare("INSERT INTO $this->table (day, $names) VALUES (?, $marks)");
            foreach ($changes->added as $record) {
                $add->execute([$record->day()->asString(), ...($this->values)($record)]);
                $added($record);
            }
            $change = $this->pdo->prepare("UPDATE $this->table SET ($names) = ROW($marks) WHERE day = ?");
            foreach ($changes->changed as $record) {
                $change->execute([...($this->values)($record), $record->day()->asString()]);
            }
            $remove = $this->pdo->prepare("DELETE FROM $this->table WHERE day = ?");
            foreach ($changes->removed as $record) {
                $remove->execute([$record->day()->asString()]);
            }
        }, "The changes to $this->table could not be saved");
    }

    /** How many days are kept of those asked for. */
    public function count(?Day $from, ?Day $before): int
    {
        [$within, $values] = Rows::within($from, $before);
        $rows = new Rows($this->pdo)->read("SELECT COUNT(*) AS total FROM $this->table WHERE $within", $values);

        return Rows::int($rows[0]['total'] ?? null) ?? 0;
    }
}
