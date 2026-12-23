<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Domain\SyncState;
use App\Domain\SyncStatus;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;

/** The sync's status in the one row of `sync_state`. */
final readonly class PostgresSyncState implements SyncState
{
    public function __construct(private PDO $pdo)
    {
    }

    public function status(): SyncStatus
    {
        $row = $this->run(
            'SELECT ' . Times::column('last_sync_at') . ', ' . Times::column('last_success_at') . ', '
            . Times::column('failing_since') . ', problem, what_to_do, owner_must_act, history_read,'
            . ' sleep_history_read, heart_rate_history_read, hrv_history_read, calories_history_read,'
            . ' asked_at IS NOT NULL AS asked, history_asked FROM sync_state',
            [],
        );
        $problem = $row['problem'] ?? null;
        $whatToDo = $row['what_to_do'] ?? null;

        return new SyncStatus(
            Times::read($row['last_sync_at'] ?? null),
            Times::read($row['last_success_at'] ?? null),
            Times::read($row['failing_since'] ?? null),
            is_string($problem)
                ? new GarminProblem($problem, is_string($whatToDo) ? $whatToDo : '', $row['owner_must_act'] === true)
                : null,
            array_values(array_filter(
                Kind::cases(),
                static fn (Kind $kind): bool => ($row[self::history($kind)] ?? null) === true,
            )),
            ($row['asked'] ?? null) === true,
            ($row['history_asked'] ?? null) === true,
        );
    }

    public function finish(SyncStatus $status, DateTimeImmutable $startedAt): void
    {
        $this->run(
            'UPDATE sync_state SET last_sync_at = :sync, last_success_at = :success, failing_since = :since,'
            . ' problem = :problem, what_to_do = :whatToDo, owner_must_act = CAST(:ownerMustAct AS boolean),'
            . ' history_read = CAST(:weightRead AS boolean), sleep_history_read = CAST(:sleepRead AS boolean),'
            . ' heart_rate_history_read = CAST(:heartRateRead AS boolean),'
            . ' hrv_history_read = CAST(:hrvRead AS boolean),'
            . ' calories_history_read = CAST(:caloriesRead AS boolean),'
            . ' history_asked = history_asked AND asked_at > CAST(:started AS timestamptz),'
            . ' asked_at = CASE WHEN asked_at > CAST(:started2 AS timestamptz) THEN asked_at END',
            [
                'sync' => Times::write($status->lastSyncAt),
                'success' => Times::write($status->lastSuccessAt),
                'since' => Times::write($status->failingSince),
                'problem' => $status->problem?->message,
                'whatToDo' => $status->problem?->whatToDo,
                'ownerMustAct' => $status->problem?->ownerMustAct === true ? 'true' : 'false',
                'weightRead' => $status->hasHistoryOf(Kind::Weight) ? 'true' : 'false',
                'sleepRead' => $status->hasHistoryOf(Kind::Sleep) ? 'true' : 'false',
                'heartRateRead' => $status->hasHistoryOf(Kind::HeartRate) ? 'true' : 'false',
                'hrvRead' => $status->hasHistoryOf(Kind::Hrv) ? 'true' : 'false',
                'caloriesRead' => $status->hasHistoryOf(Kind::Calories) ? 'true' : 'false',
                'started' => Times::write($startedAt),
                'started2' => Times::write($startedAt),
            ],
        );
    }

    public function ask(bool $wholeHistory, DateTimeImmutable $at): void
    {
        $this->run(
            'UPDATE sync_state SET asked_at = :at, history_asked = history_asked OR CAST(:history AS boolean)',
            ['at' => Times::write($at), 'history' => $wholeHistory ? 'true' : 'false'],
        );
    }

    /** The column that says whether the kind's history came in. */
    private static function history(Kind $kind): string
    {
        return match ($kind) {
            Kind::Weight => 'history_read',
            Kind::Sleep => 'sleep_history_read',
            Kind::HeartRate => 'heart_rate_history_read',
            Kind::Hrv => 'hrv_history_read',
            Kind::Calories => 'calories_history_read',
        };
    }

    /**
     * @param array<string, ?string> $values
     * @return array<array-key, mixed> the first row, when it gives any
     */
    private function run(string $sql, array $values): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);
            $row = $statement->columnCount() === 0 ? [] : $statement->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? $row : [];
        } catch (PDOException $exception) {
            throw new RuntimeException(
                'The sync\'s status could not be reached: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }
}
