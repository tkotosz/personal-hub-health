<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ReadModel\ListedHeartDay;
use App\Application\ListHeartDays\ReadModel\ListedHeartDays;
use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ReadModel\ListedNights;
use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartPeriod;
use App\Application\ShowHeartTrend\ReadModel\HeartTrends;
use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepPeriod;
use App\Application\ShowSleepTrend\ReadModel\SleepTrends;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Domain\BurnedDays;
use App\Domain\DayChanges;
use App\Domain\Days;
use App\Domain\HeartDays;
use App\Domain\HrvNights;
use App\Domain\HrvStatus;
use App\Domain\Night;
use App\Domain\Nights;
use App\Domain\SleepPhases;
use App\Infrastructure\InMemory\InMemoryBurnedDays;
use App\Infrastructure\InMemory\InMemoryHeartDays;
use App\Infrastructure\InMemory\InMemoryHrvNights;
use App\Infrastructure\InMemory\InMemoryNights;
use App\Infrastructure\Postgres\PostgresBurnedDays;
use App\Infrastructure\Postgres\PostgresHeartDays;
use App\Infrastructure\Postgres\PostgresHrvNights;
use App\Infrastructure\Postgres\PostgresNights;
use App\Infrastructure\Postgres\Transaction;
use App\Tests\Support\Made;
use App\Tests\Support\PostgresSchema;
use Closure;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

/** The same cases for the nights, the heart rates and the calories burned in memory and in PostgreSQL. */
final class DayRecordsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): (Nights&ListedNights&SleepTrends)}> */
    public static function nights(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryNights => new InMemoryNights()];
        yield 'PostgreSQL' => [static fn (): PostgresNights => self::postgresNights()];
    }

    /** @return iterable<string, array{Closure(): array{HeartDays&ListedHeartDays&HeartTrends, HrvNights}}> */
    public static function hearts(): iterable
    {
        yield 'in memory' => [static function (): array {
            $hrv = new InMemoryHrvNights();

            return [new InMemoryHeartDays($hrv), $hrv];
        }];
        yield 'PostgreSQL' => [static function (): array {
            $pdo = self::postgres();

            return [
                new PostgresHeartDays($pdo, new Transaction($pdo)),
                new PostgresHrvNights($pdo, new Transaction($pdo)),
            ];
        }];
    }

    /** @param Closure(): (Nights&ListedNights&SleepTrends) $store */
    #[DataProvider('nights')]
    public function testANightComesBackAsItWas(Closure $store): void
    {
        $nights = $store();
        $whole = Made::night('2026-12-14', 25800, new SleepPhases(5400, 14400, 6000, 900), 81, 51);
        $bare = Made::night('2026-12-15');
        $nights->apply(new DayChanges([$bare, $whole]), true);

        $kept = $nights->of(self::december());

        self::assertCount(2, $kept);
        self::assertTrue($kept[0]->equals($whole), 'the oldest first');
        self::assertTrue($kept[1]->equals($bare));
        self::assertTrue($nights->nightPage(new NightsQuery(1))->nights[0]->equals($bare));
    }

    /** @param Closure(): (Nights&ListedNights&SleepTrends) $store */
    #[DataProvider('nights')]
    public function testChangesAreMade(Closure $store): void
    {
        $nights = $store();
        $gone = Made::night('2026-12-15');
        $nights->apply(new DayChanges([Made::night('2026-12-14', 20000), $gone]), true);
        $corrected = Made::night('2026-12-14', 21000, new SleepPhases(1, 2, 3, 4), 60, 55);

        $nights->apply(new DayChanges([], [$corrected], [$gone]), true);

        $kept = $nights->of(self::december());
        self::assertCount(1, $kept);
        self::assertTrue($kept[0]->equals($corrected));
    }

    /** @param Closure(): (Nights&ListedNights&SleepTrends) $store */
    #[DataProvider('nights')]
    public function testPagesGoFromTheNewestAndKeepToTheDaysAskedFor(Closure $store): void
    {
        $nights = $store();
        $nights->apply(new DayChanges(array_map(
            static fn (int $day) => Made::night(sprintf('2026-12-%02d', $day)),
            range(1, 6),
        )), false);
        $day = static fn (Night $night): string => $night->day()->asString();
        [$from, $before] = [Made::day('2026-12-02'), Made::day('2026-12-05')];

        $page = $nights->nightPage(new NightsQuery(2, null, $from, $before));
        $next = $nights->nightPage(new NightsQuery(2, Made::day('2026-12-03'), $from, $before));

        self::assertSame(['2026-12-04', '2026-12-03'], array_map($day, $page->nights));
        self::assertSame([true, 3], [$page->hasNextPage, $page->totalCount]);
        self::assertSame(['2026-12-02'], array_map($day, $next->nights));
        self::assertSame([false, 3], [$next->hasNextPage, $next->totalCount]);
    }

    /** @param Closure(): (Nights&ListedNights&SleepTrends) $store */
    #[DataProvider('nights')]
    public function testNightsAreSummedUp(Closure $store): void
    {
        $nights = $store();
        self::assertSame([], $nights->sleepTrend(new SleepTrendQuery(PeriodLength::Week))->periods);
        $nights->apply(new DayChanges([
            Made::night('2026-12-06', 30000),
            Made::night('2026-12-07', 24000, new SleepPhases(5000, 13000, 6000, 600), 70, 50),
            Made::night('2026-12-13', 27001, new SleepPhases(6000, 14000, 7001, 800), 81, 53),
        ]), false);

        $weeks = $nights->sleepTrend(new SleepTrendQuery(PeriodLength::Week))->periods;
        $days = $nights->sleepTrend(new SleepTrendQuery(
            PeriodLength::Day,
            Made::day('2026-12-07'),
            Made::day('2026-12-13'),
        ))->periods;
        $months = $nights->sleepTrend(new SleepTrendQuery(PeriodLength::Month))->periods;

        self::assertEquals([
            new SleepPeriod(Made::day('2026-11-30'), 1, 30000.0, 30000, 30000, null, null, null, null, null, null),
            new SleepPeriod(
                Made::day('2026-12-07'),
                2,
                25500.5,
                24000,
                27001,
                5500.0,
                13500.0,
                6500.5,
                700.0,
                75.5,
                51.5,
            ),
        ], $weeks);
        self::assertCount(1, $days);
        self::assertSame(['2026-12-01', 3], [$months[0]->startsOn->asString(), $months[0]->count]);
    }

    /** @param Closure(): array{HeartDays&ListedHeartDays&HeartTrends, HrvNights} $stores */
    #[DataProvider('hearts')]
    public function testHeartRatesComeBackWithTheVariabilityOfTheirNight(Closure $stores): void
    {
        [$days, $hrv] = $stores();
        $watchOff = Made::heartDay('2026-12-15', null);
        $both = Made::heartDay('2026-12-14', 52, 44, 171);
        $night = Made::hrvNight('2026-12-14', 61, HrvStatus::Balanced);
        $days->apply(new DayChanges([$both, $watchOff, Made::heartDay('2026-12-13', 50)]), true);
        $hrv->apply(new DayChanges([$night, Made::hrvNight('2026-12-13', 58)]), true);

        $page = $days->heartDayPage(new HeartDaysQuery(2));
        $next = $days->heartDayPage(new HeartDaysQuery(2, Made::day('2026-12-14')));

        self::assertEquals([new ListedHeartDay($watchOff, null), new ListedHeartDay($both, $night)], $page->days);
        self::assertSame([true, 3], [$page->hasNextPage, $page->totalCount]);
        self::assertSame([1, false], [count($next->days), $next->hasNextPage]);
        self::assertEquals($night, $hrv->of(self::december())[1]);
        self::assertEquals($both, $days->of(self::december())[1]);
    }

    /** @param Closure(): array{HeartDays&ListedHeartDays&HeartTrends, HrvNights} $stores */
    #[DataProvider('hearts')]
    public function testHeartRatesAreChangedAndSummedUp(Closure $stores): void
    {
        [$days, $hrv] = $stores();
        $days->apply(new DayChanges([
            Made::heartDay('2026-11-20', null),
            Made::heartDay('2026-12-13', 70),
            Made::heartDay('2026-12-14', 53),
            Made::heartDay('2026-12-15', 40),
        ]), false);
        $hrv->apply(new DayChanges([Made::hrvNight('2026-12-13', 20), Made::hrvNight('2026-12-14', 55)]), false);

        $days->apply(
            new DayChanges([], [Made::heartDay('2026-12-13', 50)], [Made::heartDay('2026-12-15', 40)]),
            false,
        );
        $hrv->apply(new DayChanges([], [Made::hrvNight('2026-12-13', 60)]), false);

        self::assertEquals([
            new HeartPeriod(Made::day('2026-11-01'), 1, null, null, null, null),
            new HeartPeriod(Made::day('2026-12-01'), 2, 51.5, 50, 53, 57.5),
        ], $days->heartTrend(new HeartTrendQuery(PeriodLength::Month))->periods);
    }

    /** @return iterable<string, array{Closure(): BurnedDays}> */
    public static function burned(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryBurnedDays => new InMemoryBurnedDays()];
        yield 'PostgreSQL' => [static function (): PostgresBurnedDays {
            $pdo = self::postgres();

            return new PostgresBurnedDays($pdo, new Transaction($pdo));
        }];
    }

    /** @param Closure(): BurnedDays $store */
    #[DataProvider('burned')]
    public function testCaloriesBurnedAreKeptAndChanged(Closure $store): void
    {
        $days = $store();
        $gone = Made::burnedDay('2026-12-13', 2400);
        $still = Made::burnedDay('2026-12-14', 2600, 0);
        $days->apply(new DayChanges([$still, Made::burnedDay('2026-12-15', 900, 50), $gone]), true);
        $later = Made::burnedDay('2026-12-15', 2700, 650);

        $days->apply(new DayChanges([], [$later], [$gone]), true);

        self::assertEquals([$still, $later], $days->of(self::december()));
    }

    public function testOnlyANewNightHasAnEventAndOnlyWhenAnnounced(): void
    {
        $nights = self::postgresNights();
        $nights->apply(new DayChanges([Made::night('2026-12-13')]), false);
        self::assertSame([], self::eventTypes());

        $nights->apply(new DayChanges(
            [Made::night('2026-12-14')],
            [Made::night('2026-12-13', 20000)],
        ), true);

        self::assertSame(['health.night.recorded'], self::eventTypes());
    }

    public function testAllOrNothingIsSaved(): void
    {
        $nights = self::postgresNights();

        try {
            $nights->apply(new DayChanges([Made::night('2026-12-14'), Made::night('2026-12-14')]), true);
            self::fail('Two nights of one day were kept');
        } catch (RuntimeException) {
            self::assertSame([], $nights->of(self::december()));
            self::assertSame([], self::eventTypes());
        }
    }

    private static function december(): Days
    {
        return Days::recent(new DateTimeImmutable('2026-12-20T08:00:00Z'));
    }

    /** @return list<mixed> the types of the events recorded */
    private static function eventTypes(): array
    {
        $types = self::$schema?->pdo->query('SELECT type FROM outbox');

        return $types instanceof PDOStatement ? array_values($types->fetchAll(PDO::FETCH_COLUMN)) : [];
    }

    private static function postgresNights(): PostgresNights
    {
        $pdo = self::postgres();

        return new PostgresNights($pdo, new EventRecorder(new PdoOutbox($pdo), 'health'), new Transaction($pdo));
    }

    private static function postgres(): PDO
    {
        self::$schema = PostgresSchema::create();

        return self::$schema->pdo;
    }
}
