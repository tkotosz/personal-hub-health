<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListHeartDays\ReadModel\ListedHeartDays;
use App\Application\ListNights\ReadModel\ListedNights;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ShowHeartTrend\ReadModel\HeartTrends;
use App\Application\ShowSleepTrend\ReadModel\SleepTrends;
use App\Application\ShowTrend\ReadModel\Trends;
use App\Domain\BurnedDays;
use App\Domain\Garmin;
use App\Domain\HeartDays;
use App\Domain\HrvNights;
use App\Domain\Nights;
use App\Domain\Notices;
use App\Domain\SyncState;
use App\Domain\WeighIns;
use App\Infrastructure\InMemory\InMemoryBurnedDays;
use App\Infrastructure\InMemory\InMemoryGarmin;
use App\Infrastructure\InMemory\InMemoryHeartDays;
use App\Infrastructure\InMemory\InMemoryHrvNights;
use App\Infrastructure\InMemory\InMemoryNights;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySyncState;
use App\Infrastructure\InMemory\InMemoryWeighIns;
use App\Tests\Support\TestClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * adapters in place of PostgreSQL and Garmin, a clock the tests move, and an SQLite database in
 * memory with the service's tables for what reads the database directly (health, metrics): what the
 * application tests (Behat calls `create()` for each scenario, behat.php), the port tests and the
 * end-to-end tests run on. No broker: nothing here sends events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $weighIns = new InMemoryWeighIns();
        $nights = new InMemoryNights();
        $hrvNights = new InMemoryHrvNights();
        $heartDays = new InMemoryHeartDays($hrvNights);
        $burnedDays = new InMemoryBurnedDays();
        $state = new InMemorySyncState();
        $garmin = new InMemoryGarmin();
        $notices = new InMemoryNotices();
        $clock = new TestClock();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryWeighIns::class => $weighIns,
            WeighIns::class => $weighIns,
            ListedWeighIns::class => $weighIns,
            Trends::class => $weighIns,
            InMemoryNights::class => $nights,
            Nights::class => $nights,
            ListedNights::class => $nights,
            SleepTrends::class => $nights,
            InMemoryHrvNights::class => $hrvNights,
            HrvNights::class => $hrvNights,
            InMemoryHeartDays::class => $heartDays,
            HeartDays::class => $heartDays,
            ListedHeartDays::class => $heartDays,
            HeartTrends::class => $heartDays,
            InMemoryBurnedDays::class => $burnedDays,
            BurnedDays::class => $burnedDays,
            InMemorySyncState::class => $state,
            SyncState::class => $state,
            InMemoryGarmin::class => $garmin,
            Garmin::class => $garmin,
            InMemoryNotices::class => $notices,
            Notices::class => $notices,
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE weigh_ins (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE nights (day TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE heart_days (day TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE burned_days (day TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE sync_state (problem TEXT)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
