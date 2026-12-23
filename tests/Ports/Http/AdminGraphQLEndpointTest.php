<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AskSync\AskSync;
use App\Application\AskSync\Data\SyncWish;
use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ListWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ReadModel\Trend;
use App\Application\ShowTrend\ShowTrend;
use App\Domain\BodyComposition;
use App\Domain\GarminProblem;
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

    public function testTheStatus(): void
    {
        $at = new DateTimeImmutable('2026-12-16T08:00:00Z');
        $answer = self::send(self::query(
            '{ healthStatus { lastSyncAt lastSuccessAt failingSince problem { message whatToDo ownerMustAct }'
            . ' historyRead syncAsked } }',
        ), [ShowStatus::class => StandIn::giving(
            new SyncStatus($at, null, $at, new GarminProblem('Refused', 'A new key.', true), false, true),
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
