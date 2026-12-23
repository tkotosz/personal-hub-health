<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AskSync\AskSync;
use App\Application\AskSync\Data\SyncWish;
use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ListHeartDays;
use App\Application\ListHeartDays\ReadModel\HeartDayPage;
use App\Application\ListHeartDays\ReadModel\ListedHeartDay;
use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ListNights;
use App\Application\ListNights\ReadModel\NightPage;
use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ListWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Application\ShowBurned\Data\BurnedQuery;
use App\Application\ShowBurned\ReadModel\BurnedCourse;
use App\Application\ShowBurned\ReadModel\BurnedOn;
use App\Application\ShowBurned\ShowBurned;
use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartPeriod;
use App\Application\ShowHeartTrend\ReadModel\HeartTrend;
use App\Application\ShowHeartTrend\ShowHeartTrend;
use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepPeriod;
use App\Application\ShowSleepTrend\ReadModel\SleepTrend;
use App\Application\ShowSleepTrend\ShowSleepTrend;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ShowTrend;
use App\Domain\BodyComposition;
use App\Domain\GarminProblem;
use App\Domain\HrvStatus;
use App\Domain\SleepPhases;
use App\Domain\SyncStatus;
use App\Domain\WeighIn;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\Made;
use App\Tests\TestContainer;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** The GraphQL endpoint on requests, stand-ins in place of its use cases: the translation both ways. */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testAPageOfWeighIns(): void
    {
        $list = StandIn::giving(new WeighInPage([
            new WeighIn('01a27107-56df-7b9b-a174-24084c7e6578', Made::reading(
                '2026-12-14T06:30:00.250Z',
                80100,
                new BodyComposition(25.2, 21.35, 56.0, 33210, 3400),
            )),
            new WeighIn('01a27108-0000-7000-8000-000000000000', Made::reading('2026-12-13T06:30:00Z', 80300)),
        ], true, 7));

        $answer = self::send(self::query(
            '{ weighIns(first: 2, after: "MDFhMjcxMDgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAw",'
            . ' from: "2026-12-01T00:00:00.000Z", to: "2027-01-01T00:00:00.000Z") {'
            . ' nodes { id measuredAt day weightKilograms bmi bodyFatPercent bodyWaterPercent muscleMassKilograms'
            . ' boneMassKilograms } pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListWeighIns::class => $list]);

        self::assertEquals(new WeighInsQuery(
            2,
            '01a27108-0000-7000-8000-000000000000',
            new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC')),
            new DateTimeImmutable('2027-01-01', new DateTimeZone('UTC')),
        ), $list->received());
        self::assertSame(['data' => ['weighIns' => [
            'nodes' => [[
                'id' => '01a27107-56df-7b9b-a174-24084c7e6578',
                'measuredAt' => '2026-12-14T06:30:00.250Z',
                'day' => '2026-12-14',
                'weightKilograms' => 80.1,
                'bmi' => 25.2,
                'bodyFatPercent' => 21.35,
                'bodyWaterPercent' => 56,
                'muscleMassKilograms' => 33.21,
                'boneMassKilograms' => 3.4,
            ], [
                'id' => '01a27108-0000-7000-8000-000000000000',
                'measuredAt' => '2026-12-13T06:30:00.000Z',
                'day' => '2026-12-13',
                'weightKilograms' => 80.3,
                'bmi' => null,
                'bodyFatPercent' => null,
                'bodyWaterPercent' => null,
                'muscleMassKilograms' => null,
                'boneMassKilograms' => null,
            ]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'MDFhMjcxMDgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAw'],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{string, PeriodLength}> */
    public static function periods(): iterable
    {
        yield 'days' => ['(by: DAY)', PeriodLength::Day];
        yield 'weeks, when nothing is said' => ['', PeriodLength::Week];
        yield 'months' => ['(by: MONTH)', PeriodLength::Month];
    }

    #[DataProvider('periods')]
    public function testATrend(string $arguments, PeriodLength $by): void
    {
        $trend = StandIn::giving(new Trend([
            new Period(Made::day('2026-12-14'), 3, 80166.666, 79900, 80501, 21.333333, 33210.4),
        ]));

        $answer = self::send(self::query(
            "{ weightTrend$arguments { startsOn count averageKilograms lowestKilograms highestKilograms bodyFatPercent"
            . ' muscleMassKilograms } }',
        ), [ShowTrend::class => $trend]);

        self::assertEquals(new TrendQuery($by), $trend->received());
        self::assertSame(['data' => ['weightTrend' => [[
            'startsOn' => '2026-12-14',
            'count' => 3,
            'averageKilograms' => 80.167,
            'lowestKilograms' => 79.9,
            'highestKilograms' => 80.501,
            'bodyFatPercent' => 21.33,
            'muscleMassKilograms' => 33.21,
        ]]]], Responses::json($answer));
    }

    public function testAPageOfNights(): void
    {
        $list = StandIn::giving(new NightPage([
            Made::night('2026-12-15', 25830, new SleepPhases(5400, 14400, 6030, 900), 81, 51),
            Made::night('2026-12-14', 25200),
        ], true, 9));

        $answer = self::send(self::query(
            '{ nights(first: 2, after: "2026-12-16", from: "2026-12-01", to: "2027-01-01") {'
            . ' nodes { id day startedAt endedAt bedtime wakeTime asleepMinutes napMinutes deepMinutes lightMinutes'
            . ' remMinutes awakeMinutes score averageHeartRate } pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListNights::class => $list]);

        self::assertEquals(
            new NightsQuery(2, Made::day('2026-12-16'), Made::day('2026-12-01'), Made::day('2027-01-01')),
            $list->received(),
        );
        $times = ['bedtime' => '22:30', 'wakeTime' => '06:30'];
        self::assertSame(['data' => ['nights' => [
            'nodes' => [[
                'id' => '2026-12-15',
                'day' => '2026-12-15',
                'startedAt' => '2026-12-14T21:30:00.000Z',
                'endedAt' => '2026-12-15T05:30:00.000Z',
                ...$times,
                'asleepMinutes' => 431,
                'napMinutes' => 0,
                'deepMinutes' => 90,
                'lightMinutes' => 240,
                'remMinutes' => 101,
                'awakeMinutes' => 15,
                'score' => 81,
                'averageHeartRate' => 51,
            ], [
                'id' => '2026-12-14',
                'day' => '2026-12-14',
                'startedAt' => '2026-12-13T21:30:00.000Z',
                'endedAt' => '2026-12-14T05:30:00.000Z',
                ...$times,
                'asleepMinutes' => 420,
                'napMinutes' => 0,
                'deepMinutes' => null,
                'lightMinutes' => null,
                'remMinutes' => null,
                'awakeMinutes' => null,
                'score' => null,
                'averageHeartRate' => null,
            ]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => '2026-12-14'],
            'totalCount' => 9,
        ]]], Responses::json($answer));
    }

    public function testAPageOfHeartRates(): void
    {
        $list = StandIn::giving(new HeartDayPage([
            new ListedHeartDay(
                Made::heartDay('2026-12-15', 52, 44, 171),
                Made::hrvNight('2026-12-15', 61, HrvStatus::Balanced),
            ),
            new ListedHeartDay(Made::heartDay('2026-12-14', null, 47, 120), null),
        ], false, 2));

        $answer = self::send(self::query(
            '{ heartDays { nodes { id day resting lowest highest hrv { lastNight weekly usualFrom usualTo status } }'
            . ' pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListHeartDays::class => $list]);

        self::assertEquals(new HeartDaysQuery(20), $list->received());
        self::assertSame(['data' => ['heartDays' => [
            'nodes' => [[
                'id' => '2026-12-15',
                'day' => '2026-12-15',
                'resting' => 52,
                'lowest' => 44,
                'highest' => 171,
                'hrv' => [
                    'lastNight' => 61,
                    'weekly' => 52,
                    'usualFrom' => 48,
                    'usualTo' => 66,
                    'status' => 'BALANCED',
                ],
            ], [
                'id' => '2026-12-14',
                'day' => '2026-12-14',
                'resting' => null,
                'lowest' => 47,
                'highest' => 120,
                'hrv' => null,
            ]],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => '2026-12-14'],
            'totalCount' => 2,
        ]]], Responses::json($answer));
    }

    public function testASleepTrend(): void
    {
        $trend = StandIn::giving(new SleepTrend([new SleepPeriod(
            Made::day('2026-12-14'),
            3,
            25500.5,
            24000,
            27001,
            5500.0,
            13500.0,
            6500.5,
            null,
            75.55,
            51.25,
        )]));

        $answer = self::send(self::query(
            '{ sleepTrend(by: MONTH, from: "2026-12-01") { startsOn count averageMinutes shortestMinutes'
            . ' longestMinutes deepMinutes lightMinutes remMinutes awakeMinutes score averageHeartRate } }',
        ), [ShowSleepTrend::class => $trend]);

        self::assertEquals(new SleepTrendQuery(PeriodLength::Month, Made::day('2026-12-01')), $trend->received());
        self::assertSame(['data' => ['sleepTrend' => [[
            'startsOn' => '2026-12-14',
            'count' => 3,
            'averageMinutes' => 425,
            'shortestMinutes' => 400,
            'longestMinutes' => 450,
            'deepMinutes' => 92,
            'lightMinutes' => 225,
            'remMinutes' => 108,
            'awakeMinutes' => null,
            'score' => 75.6,
            'averageHeartRate' => 51.3,
        ]]]], Responses::json($answer));
    }

    public function testAHeartRateTrend(): void
    {
        $trend = StandIn::giving(new HeartTrend([
            new HeartPeriod(Made::day('2026-12-14'), 7, 52.333, 50, 55, 58.26),
        ]));

        $answer = self::send(self::query(
            '{ heartTrend(to: "2026-12-21") { startsOn count averageResting lowestResting highestResting'
            . ' averageHrv } }',
        ), [ShowHeartTrend::class => $trend]);

        self::assertEquals(
            new HeartTrendQuery(PeriodLength::Week, null, Made::day('2026-12-21')),
            $trend->received(),
        );
        self::assertSame(['data' => ['heartTrend' => [[
            'startsOn' => '2026-12-14',
            'count' => 7,
            'averageResting' => 52.3,
            'lowestResting' => 50,
            'highestResting' => 55,
            'averageHrv' => 58.3,
        ]]]], Responses::json($answer));
    }

    public function testTheCaloriesBurned(): void
    {
        $burned = StandIn::giving(new BurnedCourse([
            new BurnedOn(Made::day('2026-12-14'), Made::burnedDay('2026-12-14', 2600, 500), 2449.5),
            new BurnedOn(Made::day('2026-12-15'), null, null),
        ]));

        $answer = self::send(self::query(
            '{ burnedDays(from: "2026-12-14", through: "2026-12-15") { day total resting active usual } }',
        ), [ShowBurned::class => $burned]);

        self::assertEquals(new BurnedQuery(Made::day('2026-12-14'), Made::day('2026-12-15')), $burned->received());
        self::assertSame(
            ['data' => ['burnedDays' => [[
            'day' => '2026-12-14',
            'total' => 2600,
            'resting' => 2100,
            'active' => 500,
            'usual' => 2450,
            ], ['day' => '2026-12-15', 'total' => null, 'resting' => null, 'active' => null, 'usual' => null]]]],
            Responses::json($answer)
        );
    }

    public function testFourHundredDaysOfCaloriesAreGivenAtOnce(): void
    {
        $burned = StandIn::giving(new BurnedCourse([]));

        $answer = self::send(self::query(
            '{ burnedDays(from: "2025-11-16", through: "2026-12-20") { day } }',
        ), [ShowBurned::class => $burned]);

        self::assertSame(['data' => ['burnedDays' => []]], Responses::json($answer));
    }

    /** @return iterable<string, array{string}> */
    public static function noDays(): iterable
    {
        yield 'days in the wrong order' => ['{ burnedDays(from: "2026-12-15", through: "2026-12-14") { day } }'];
        yield 'more than 400 days' => ['{ burnedDays(from: "2025-11-15", through: "2026-12-20") { day } }'];
        yield 'a day that is none' => ['{ nights(from: "2026-02-30") { totalCount } }'];
        yield 'a cursor of another list' => ['{ heartDays(after: "MDFhMjcxMDg=") { totalCount } }'];
    }

    #[DataProvider('noDays')]
    public function testADayThatIsNoneIsAGraphQLError(string $query): void
    {
        $json = Responses::json(self::send(self::query($query), []));

        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheStatus(): void
    {
        $at = new DateTimeImmutable('2026-12-16T08:00:00Z');
        $answer = self::send(self::query(
            '{ healthStatus { lastSyncAt lastSuccessAt failingSince problem { message whatToDo ownerMustAct }'
            . ' historyRead syncAsked } }',
        ), [ShowStatus::class => StandIn::giving(
            new SyncStatus($at, null, $at, new GarminProblem('Refused', 'A new key.', true), [], true),
        )]);

        self::assertSame(['data' => ['healthStatus' => [
            'lastSyncAt' => '2026-12-16T08:00:00.000Z',
            'lastSuccessAt' => null,
            'failingSince' => '2026-12-16T08:00:00.000Z',
            'problem' => ['message' => 'Refused', 'whatToDo' => 'A new key.', 'ownerMustAct' => true],
            'historyRead' => false,
            'syncAsked' => true,
        ]]], Responses::json($answer));
    }

    public function testASyncIsAskedFor(): void
    {
        $ask = StandIn::giving(new SyncStatus(asked: true));

        $answer = self::send(self::query(
            'mutation { syncHealth(wholeHistory: true) {'
                . ' status { syncAsked problem { message } } userErrors { code } } }',
        ), [AskSync::class => $ask]);

        self::assertEquals(new SyncWish(true), $ask->received());
        self::assertSame(['data' => ['syncHealth' => [
            'status' => ['syncAsked' => true, 'problem' => null],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function operations(): iterable
    {
        yield 'weighIns' => ['{ weighIns { totalCount } }', ListWeighIns::class];
        yield 'weightTrend' => ['{ weightTrend { count } }', ShowTrend::class];
        yield 'nights' => ['{ nights { totalCount } }', ListNights::class];
        yield 'sleepTrend' => ['{ sleepTrend { count } }', ShowSleepTrend::class];
        yield 'heartDays' => ['{ heartDays { totalCount } }', ListHeartDays::class];
        yield 'heartTrend' => ['{ heartTrend { count } }', ShowHeartTrend::class];
        yield 'burnedDays' => [
            '{ burnedDays(from: "2026-12-14", through: "2026-12-14") { day } }',
            ShowBurned::class,
        ];
        yield 'healthStatus' => ['{ healthStatus { historyRead } }', ShowStatus::class];
        yield 'syncHealth' => ['mutation { syncHealth { status { syncAsked } } }', AskSync::class];
    }

    /** @param class-string $useCase */
    #[DataProvider('operations')]
    public function testAStoreThatIsDownIsAGraphQLError(string $query, string $useCase): void
    {
        $answer = self::send(
            self::query($query),
            [$useCase => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'step'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testATimeThatIsNoneIsAGraphQLError(): void
    {
        $json = Responses::json(self::send(self::query('{ weighIns(from: "soon-ish") { totalCount } }'), []));

        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
    }

    private static function query(string $query): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
