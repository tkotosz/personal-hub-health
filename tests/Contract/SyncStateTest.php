<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Domain\SyncState;
use App\Domain\SyncStatus;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Infrastructure\Postgres\PostgresSyncState;
use App\Tests\Support\PostgresSchema;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The same cases for the sync's status in memory and in PostgreSQL. */
final class SyncStateTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): SyncState}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): SyncState => new InMemorySyncState()];
        yield 'PostgreSQL' => [static function (): SyncState {
            self::$schema = PostgresSchema::create();

            return new PostgresSyncState(self::$schema->pdo);
        }];
    }

    /** @param Closure(): SyncState $store */
    #[DataProvider('stores')]
    public function testAStatusComesBackAsItWas(Closure $store): void
    {
        $state = $store();
        $at = new DateTimeImmutable('2026-12-16T08:00:00.123Z');
        self::assertEquals(new SyncStatus(), $state->status(), 'at first nothing has happened');

        $failed = new SyncStatus($at, null, $at, new GarminProblem('Refused', 'A new key.', true));
        $state->finish($failed, $at);
        self::assertEquals($failed, $state->status());

        $cameIn = [Kind::Weight, Kind::Hrv, Kind::Calories];
        $partly = $failed->failed(new GarminProblem('No answer', 'Wait.'), $at, $cameIn);
        $state->finish($partly, $at);
        self::assertEquals($partly, $state->status());
        self::assertSame($cameIn, $state->status()->historiesRead);

        $succeeded = $failed->succeeded($at->modify('+1 hour'));
        $state->finish($succeeded, $at->modify('+1 hour'));
        self::assertEquals($succeeded, $state->status());
    }

    /** @param Closure(): SyncState $store */
    #[DataProvider('stores')]
    public function testAWishIsDoneWithTheSyncThatStartedAfterIt(Closure $store): void
    {
        $state = $store();
        $asked = new DateTimeImmutable('2026-12-16T08:00:00Z');
        $state->ask(true, $asked);
        $state->ask(false, $asked);
        self::assertTrue($state->status()->asked);
        self::assertTrue($state->status()->historyAsked);

        $state->finish(new SyncStatus($asked), $asked->modify('-1 second'));
        self::assertTrue($state->status()->asked, 'asked while a sync was running: another one follows');
        self::assertTrue($state->status()->historyAsked);

        $state->finish(new SyncStatus($asked), $asked);
        self::assertFalse($state->status()->asked);
        self::assertFalse($state->status()->historyAsked);
    }
}
