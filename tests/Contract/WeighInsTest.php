<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trends;
use App\Domain\BodyComposition;
use App\Domain\Changes;
use App\Domain\Days;
use App\Domain\Reading;
use App\Domain\WeighIn;
use App\Domain\WeighIns;
use App\Infrastructure\InMemory\InMemoryWeighIns;
use App\Infrastructure\Postgres\PostgresWeighIns;
use App\Infrastructure\Postgres\Transaction;
use App\Infrastructure\Uuid7;
use App\Tests\Support\Made;
use App\Tests\Support\PostgresSchema;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;

/** The same cases for the weigh-ins in memory and in PostgreSQL. */
final class WeighInsTest extends TestCase
{
    private static ?PostgresSchema $schema = null;

    protected function tearDown(): void
    {
        self::$schema?->drop();
        self::$schema = null;
    }

    /** @return iterable<string, array{Closure(): (WeighIns&ListedWeighIns&Trends)}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryWeighIns => new InMemoryWeighIns()];
        yield 'PostgreSQL' => [static fn (): PostgresWeighIns => self::postgres()];
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testAWeighInComesBackAsItWas(Closure $store): void
    {
        $weighIns = $store();
        $whole = Made::reading(
            '2026-12-14T06:30:00.250Z',
            80100,
            new BodyComposition(25.2, 21.35, 56.0, 33210, 3400),
        );
        $weightOnly = Made::reading('2026-12-15T06:30:00Z', 80300);
        $weighIns->apply(new Changes([$weightOnly, $whole]), true);

        $kept = $weighIns->of(self::december());

        self::assertCount(2, $kept);
        self::assertTrue($kept[0]->reading->equals($whole), 'the oldest first, to the millisecond');
        self::assertTrue($kept[1]->reading->equals($weightOnly));
        self::assertEquals($kept[1], $weighIns->page(new WeighInsQuery(1))->weighIns[0]);
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testChangesAreMade(Closure $store): void
    {
        $weighIns = $store();
        $weighIns->apply(new Changes([
            Made::reading('2026-12-14T06:30:00Z', 80100),
            Made::reading('2026-12-15T06:30:00Z', 80300),
        ]), true);
        [$first, $second] = $weighIns->of(self::december());
        $corrected = new WeighIn($first->id, Made::reading('2026-12-14T06:30:00Z', 79900, new BodyComposition(25.0)));

        $weighIns->apply(new Changes([], [$corrected], [$second]), true);

        self::assertEquals([$corrected], $weighIns->of(self::december()));
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testOnlyTheDaysAskedForAreGiven(Closure $store): void
    {
        $weighIns = $store();
        $weighIns->apply(new Changes([
            Made::reading('2026-11-15T23:59:00Z', 81000),
            Made::reading('2026-11-16T00:01:00Z', 80900),
            Made::reading('2026-12-17T06:30:00Z', 80000),
            Made::reading('2026-12-18T06:30:00Z', 79900),
        ]), false);

        $recent = $weighIns->of(Days::recent(new DateTimeImmutable('2026-12-16T08:00:00Z')));

        self::assertSame([80900, 80000], array_map(static fn (WeighIn $w) => $w->reading->weight->grams(), $recent));
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testAnImportedOneIsShownButNotGivenAsGarmins(Closure $store): void
    {
        $weighIns = $store();
        $imported = Made::reading('2026-12-14T06:00:00Z', 80500);
        $weighIns instanceof InMemoryWeighIns ? $weighIns->import($imported) : self::importIntoPostgres($imported);
        $weighIns->apply(new Changes([Made::reading('2026-12-14T06:00:00Z', 80100)]), false);

        $garmins = $weighIns->of(self::december());

        self::assertSame([80100], array_map(static fn (WeighIn $w) => $w->reading->weight->grams(), $garmins));
        self::assertSame(2, $weighIns->page(new WeighInsQuery(20))->totalCount);
        self::assertSame(2, $weighIns->trend(new TrendQuery(PeriodLength::Day))->periods[0]->count);
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testPagesGoFromTheNewestAndKeepToTheTimeAskedFor(Closure $store): void
    {
        $weighIns = $store();
        $weighIns->apply(new Changes(array_map(
            static fn (int $day) => Made::reading(sprintf('2026-12-%02dT06:30:00Z', $day), 80000 + $day),
            range(1, 5),
        )), false);
        $grams = static fn (WeighIn $w): int => $w->reading->weight->grams();
        $from = new DateTimeImmutable('2026-12-02T06:30:00Z');
        $before = new DateTimeImmutable('2026-12-05T06:30:00Z');

        $page = $weighIns->page(new WeighInsQuery(2, null, $from, $before));
        $next = $weighIns->page(new WeighInsQuery(2, $page->weighIns[1]->id, $from, $before));
        $unknown = $weighIns->page(new WeighInsQuery(2, '01a27107-0000-7000-8000-000000000000'));

        self::assertSame([80004, 80003], array_map($grams, $page->weighIns));
        self::assertTrue($page->hasNextPage);
        self::assertSame(3, $page->totalCount);
        self::assertSame([80002], array_map($grams, $next->weighIns));
        self::assertFalse($next->hasNextPage);
        self::assertSame(3, $next->totalCount);
        self::assertSame([], $unknown->weighIns);
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testPeriodsAreSummedUp(Closure $store): void
    {
        $weighIns = $store();
        $weighIns->apply(new Changes([
            Made::reading('2026-12-06T06:30:00Z', 81000),
            Made::reading('2026-12-07T06:30:00Z', 80000, new BodyComposition(25.0, 20.0, 55.0, 33000, 3400)),
            Made::reading('2026-12-07T18:30:00Z', 80501, new BodyComposition(25.0, 21.0, 55.0, 34000, 3400)),
            Made::reading('2026-12-13T06:30:00Z', 79000),
        ]), false);
        $from = new DateTimeImmutable('2026-12-07T00:00:00Z');

        $days = $weighIns->trend(new TrendQuery(PeriodLength::Day, $from))->periods;
        $weeks = $weighIns->trend(new TrendQuery(PeriodLength::Week))->periods;
        $month = $weighIns->trend(new TrendQuery(PeriodLength::Month, $from, $from->modify('+1 day')))->periods;

        self::assertEquals([
            new Period(Made::day('2026-12-07'), 2, 80250.5, 80000, 80501, 20.5, 33500.0),
            new Period(Made::day('2026-12-13'), 1, 79000.0, 79000, 79000, null, null),
        ], $days);
        self::assertSame(['2026-11-30', '2026-12-07'], array_map(static fn ($p) => $p->startsOn->asString(), $weeks));
        self::assertSame(3, $weeks[1]->count);
        self::assertSame(['2026-12-01'], array_map(static fn ($p) => $p->startsOn->asString(), $month));
        self::assertSame(2, $month[0]->count);
    }

    /** @param Closure(): (WeighIns&ListedWeighIns&Trends) $store */
    #[DataProvider('stores')]
    public function testWithoutWeighInsThereIsNothing(Closure $store): void
    {
        $weighIns = $store();

        self::assertSame([], $weighIns->of(self::december()));
        self::assertSame(0, $weighIns->page(new WeighInsQuery(20))->totalCount);
        self::assertSame([], $weighIns->trend(new TrendQuery(PeriodLength::Month))->periods);
    }

    public function testEventsAreRecordedWithTheChangesWhenAnnounced(): void
    {
        $weighIns = self::postgres();
        $weighIns->apply(new Changes([Made::reading('2026-12-14T06:30:00Z', 80100)]), false);
        self::assertSame([], self::events());
        $weighIns->apply(new Changes([Made::reading('2026-12-15T06:30:00Z', 80100)]), true);
        [$first, $second] = $weighIns->of(self::december());

        $weighIns->apply(new Changes([], [$first], [$second]), true);

        self::assertSame(
            ['health.weight.changed', 'health.weight.recorded', 'health.weight.removed'],
            self::events(),
        );
    }

    public function testAllOrNothingIsSaved(): void
    {
        $weighIns = self::postgres();
        $twice = Made::reading('2026-12-14T06:30:00Z', 80100);

        try {
            $weighIns->apply(new Changes([$twice, $twice]), true);
            self::fail('Two weigh-ins of one time were kept');
        } catch (RuntimeException) {
            self::assertSame([], $weighIns->of(self::december()));
            self::assertSame([], self::events());
        }
    }

    /** As an import does it: there is no other way in for a weigh-in that is not Garmin's. */
    private static function importIntoPostgres(Reading $reading): void
    {
        $pdo = self::$schema->pdo ?? throw new LogicException('no PostgreSQL');
        $pdo->prepare('INSERT INTO weigh_ins (id, measured_at, day, weight_grams, imported) VALUES (?, ?, ?, ?, TRUE)')
            ->execute([
                Uuid7::at($reading->measuredAt),
                $reading->measuredAt->format('c'),
                $reading->day->asString(),
                $reading->weight->grams(),
            ]);
    }

    private static function december(): Days
    {
        return Days::recent(new DateTimeImmutable('2026-12-20T08:00:00Z'));
    }

    /** @return list<mixed> the types of the events recorded, sorted */
    private static function events(): array
    {
        $pdo = self::$schema->pdo ?? throw new LogicException('no PostgreSQL');
        $types = $pdo->query('SELECT type FROM outbox ORDER BY type');

        return $types === false ? [] : array_values($types->fetchAll($pdo::FETCH_COLUMN));
    }

    private static function postgres(): PostgresWeighIns
    {
        self::$schema = PostgresSchema::create();
        $pdo = self::$schema->pdo;

        return new PostgresWeighIns($pdo, new EventRecorder(new PdoOutbox($pdo), 'health'), new Transaction($pdo));
    }
}
