<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\GarminProblem;
use App\Domain\Notices;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\Postgres\PostgresNotices;
use App\Infrastructure\Postgres\Transaction;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

use function Safe\json_decode;

/** One failing streak is one notice, in memory and through the notifier (which drops a dedupe key it knows). */
final class NoticesTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): array{Notices, Closure(): int}}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): array {
            $notices = new InMemoryNotices();

            return [$notices, static fn (): int => count($notices->told)];
        }];
        yield 'PostgreSQL' => [static function (): array {
            self::$schema = PostgresSchema::create();
            $pdo = self::$schema->pdo;
            $recorder = new EventRecorder(new PdoOutbox($pdo), 'health');

            return [
                new PostgresNotices($recorder, new Transaction($pdo)),
                static fn (): int => count(array_unique(self::dedupeKeys())),
            ];
        }];
    }

    /** @param Closure(): array{Notices, Closure(): int} $adapter */
    #[DataProvider('adapters')]
    public function testAStreakIsToldOnce(Closure $adapter): void
    {
        [$notices, $told] = $adapter();
        $problem = new GarminProblem('Refused', 'A new key.', true);
        $since = new DateTimeImmutable('2026-12-16T08:00:00Z');

        $notices->tell($problem, $since);
        $notices->tell($problem, $since);
        self::assertSame(1, $told());

        $notices->tell($problem, $since->modify('+1 day'));
        self::assertSame(2, $told());
    }

    /** @return list<string> */
    private static function dedupeKeys(): array
    {
        $keys = [];
        $events = self::$schema?->pdo->query('SELECT event FROM outbox');
        foreach ($events instanceof PDOStatement ? $events->fetchAll(PDO::FETCH_COLUMN) : [] as $json) {
            $event = json_decode(is_string($json) ? $json : '', true);
            self::assertIsArray($event);
            self::assertSame('health.notification.requested', $event['type'] ?? null);
            self::assertIsArray($event['data'] ?? null);
            self::assertSame('Refused. A new key.', $event['data']['text'] ?? null);
            self::assertIsString($event['data']['dedupeKey'] ?? null);
            $keys[] = $event['data']['dedupeKey'];
        }

        return $keys;
    }
}
