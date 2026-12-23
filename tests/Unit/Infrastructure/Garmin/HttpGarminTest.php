<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Garmin;

use App\Domain\BodyComposition;
use App\Domain\DayAnswer;
use App\Domain\Days;
use App\Domain\GarminProblem;
use App\Domain\HrvStatus;
use App\Domain\Night;
use App\Domain\Readings;
use App\Domain\SleepPhases;
use App\Infrastructure\Garmin\HttpGarmin;
use App\Tests\Support\Made;
use App\Tests\Support\TestClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The Garmin client on a stand-in HTTP client playing connections and Garmin. The measurements are made up. */
final class HttpGarminTest extends TestCase
{
    private const string API = 'https://personal.connectapi.garmin.com';

    private TestClock $clock;

    /** @var list<string> `METHOD url` of each request */
    private array $requests = [];

    /** @var list<string> the authorization sent with each */
    private array $authorizations = [];

    protected function setUp(): void
    {
        $this->clock = new TestClock();
    }

    public function testMeasurementsBecomeReadings(): void
    {
        $answer = $this->garmin([self::weight([self::metric([
            'timestampGMT' => 1797229800250,
            'calendarDate' => '2026-12-14',
            'weight' => 80100.0,
            'bmi' => 25.200000762939453,
            'bodyFat' => 21.35,
            'bodyWater' => 56.0,
            'muscleMass' => 33210,
            'boneMass' => 3400,
        ]), self::metric(['timestampGMT' => 1797316200000, 'calendarDate' => '2026-12-15', 'weight' => 80300.0])])])
            ->readings($this->days());

        self::assertInstanceOf(Readings::class, $answer);
        self::assertSame(0, $answer->notUnderstood);
        self::assertCount(2, $answer->readings);
        self::assertTrue($answer->readings[0]->equals(Made::reading(
            '2026-12-14T06:30:00.250Z',
            80100,
            new BodyComposition(25.2, 21.35, 56.0, 33210, 3400),
        )));
        self::assertTrue($answer->readings[1]->equals(Made::reading('2026-12-15T06:30:00Z', 80300)));
        self::assertSame([
            'GET http://connections:8080/connections/garmin/credential',
            'POST https://personal.connectapi.garmin.com/personalapitoken-service/personal-api/personal-api-key/token',
            'GET https://personal.connectapi.garmin.com/weight-service/weight/range/2026-11-16/2026-12-17'
                . '?includeAll=true',
        ], $this->requests);
        self::assertSame(
            ['Bearer service-token', 'ApiKey made-up-key', 'Bearer made-up-token'],
            $this->authorizations,
        );
    }

    public function testATokenIsUsedForHalfADay(): void
    {
        $garmin = $this->garmin([self::weight([]), self::weight([]), self::weight([])]);

        $garmin->readings($this->days());
        $this->clock->pass(43_199);
        $garmin->readings($this->days());
        $before = count($this->tokensAskedFor());
        $this->clock->pass(1);
        $garmin->readings($this->days());

        self::assertSame([1, 2], [$before, count($this->tokensAskedFor())]);
    }

    public function testARefusedTokenIsNotUsedAgain(): void
    {
        $garmin = $this->garmin([new MockResponse('', ['http_code' => 401]), self::weight([])]);

        $refused = $garmin->readings($this->days());
        $after = $garmin->readings($this->days());

        self::assertInstanceOf(GarminProblem::class, $refused);
        self::assertFalse($refused->ownerMustAct, 'a new token may do');
        self::assertInstanceOf(Readings::class, $after);
        self::assertCount(2, $this->tokensAskedFor());
    }

    public function testWhatIsNotUnderstoodIsCounted(): void
    {
        $good = self::metric(['timestampGMT' => 1797229800000, 'calendarDate' => '2026-12-14', 'weight' => 80100.0]);

        $answer = $this->garmin([self::weight([
            $good,
            [...$good, 'weight' => null],
            [...$good, 'weight' => 0.0],
            [...$good, 'timestampGMT' => null],
            [...$good, 'calendarDate' => '2026-02-30'],
        ])])->readings($this->days());

        self::assertInstanceOf(Readings::class, $answer);
        self::assertCount(1, $answer->readings);
        self::assertSame(4, $answer->notUnderstood);
    }

    public function testNoWeighInsIsAnAnswer(): void
    {
        $answer = $this->garmin([self::weight([])])->readings($this->days());

        self::assertEquals(new Readings([]), $answer);
    }

    /** @return iterable<string, array{MockResponse, bool}> what connections or the key's exchange answers, whether the owner must act */
    public static function refusals(): iterable
    {
        yield 'not granted' => [new MockResponse('{"error": "not_granted"}', ['http_code' => 409]), true];
        yield 'connections is down' => [new MockResponse('{}', ['http_code' => 503]), false];
    }

    #[DataProvider('refusals')]
    public function testWithoutAKeyGarminIsNotAsked(MockResponse $connections, bool $ownerMustAct): void
    {
        $answer = $this->garmin([], $connections)->readings($this->days());

        self::assertInstanceOf(GarminProblem::class, $answer);
        self::assertSame($ownerMustAct, $answer->ownerMustAct);
        self::assertCount(1, $this->requests);
    }

    public function testARefusedKeyIsTheOwnersToSolve(): void
    {
        $answer = $this->garmin([], null, new MockResponse('', ['http_code' => 401]))->readings($this->days());

        self::assertInstanceOf(GarminProblem::class, $answer);
        self::assertTrue($answer->ownerMustAct);
        self::assertStringNotContainsString('made-up-key', $answer->message . $answer->whatToDo);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function oddAnswers(): iterable
    {
        yield 'too many requests' => [new MockResponse('', ['http_code' => 429])];
        yield 'no answer' => [new MockResponse('', ['error' => 'connection reset'])];
        yield 'no JSON' => [new MockResponse('<html>')];
        yield 'something else' => [new MockResponse('{"weights": []}')];
    }

    #[DataProvider('oddAnswers')]
    public function testAnOddAnswerIsAProblemThatMayPass(MockResponse $odd): void
    {
        $answer = $this->garmin([$odd])->readings($this->days());

        self::assertInstanceOf(GarminProblem::class, $answer);
        self::assertFalse($answer->ownerMustAct);
    }

    public function testNightsAreAskedForAMonthAtATime(): void
    {
        $answer = $this->garmin([
            self::json([self::night(), ['calendarDate' => null, 'sleepTimeSeconds' => null, 'retro' => false]]),
            self::json([self::night([
                'calendarDate' => '2026-11-16',
                'sleepStartTimestampGMT' => 1794777000000,
                'sleepEndTimestampGMT' => 1794803400000,
                'sleepStartTimestampLocal' => 1794780600000,
                'sleepEndTimestampLocal' => 1794807000000,
                'deepSleepSeconds' => null,
                'sleepScores' => null,
                'avgHeartRate' => null,
            ])]),
        ])->nights($this->days());

        self::assertInstanceOf(DayAnswer::class, $answer);
        self::assertSame(0, $answer->notUnderstood, 'a day without a night is understood');
        self::assertCount(2, $answer->records);
        [$old, $new] = $answer->records;
        self::assertSame(['2026-11-16', null, null, null], [
            $old->day()->asString(),
            $old->phases,
            $old->score,
            $old->averageHeartRate,
        ]);
        self::assertEquals(Night::from(
            Made::day('2026-12-15'),
            new DateTimeImmutable('2026-12-14T21:50:00Z'),
            new DateTimeImmutable('2026-12-15T05:20:00Z'),
            '22:50',
            '06:20',
            25800,
            1200,
            new SleepPhases(5400, 14400, 6000, 900),
            81,
            51,
        ), $new);
        self::assertSame([
            self::API . '/sleep-service/sleep/dailySleepSummariesByDate?startDate=2026-11-17&endDate=2026-12-17',
            self::API . '/sleep-service/sleep/dailySleepSummariesByDate?startDate=2026-11-16&endDate=2026-11-16',
        ], $this->asked());
    }

    public function testAHistoryEndsWhereAYearHasNothing(): void
    {
        $empty = array_fill(0, 11, self::json([]));
        $garmin = $this->garmin([...$empty, self::json([self::night()]), ...$empty, self::json([]), self::json([])]);

        $answer = $garmin->nights(Days::all(new DateTimeImmutable('2026-12-16T08:00:00Z')));

        self::assertInstanceOf(DayAnswer::class, $answer);
        self::assertCount(1, $answer->records, 'found after eleven months without a night');
        self::assertCount(24, $this->asked());
    }

    public function testOneSpanThatFailsFailsTheKind(): void
    {
        $answer = $this->garmin([self::json([self::night()]), new MockResponse('', ['http_code' => 504])])
            ->nights($this->days());

        self::assertInstanceOf(GarminProblem::class, $answer);
        self::assertFalse($answer->ownerMustAct);
    }

    public function testNightsNotUnderstoodAreCounted(): void
    {
        $answer = $this->garmin([self::json([
            self::night(),
            self::night(['calendarDate' => 'yesterday']),
            self::night(['sleepEndTimestampGMT' => null]),
            self::night(['sleepStartTimestampLocal' => null]),
            self::night(['sleepTimeSeconds' => 'long']),
            ['calendarDate' => '2026-12-10', 'duration' => 25800],
            'a night',
        ]), self::json([])])->nights($this->days());

        self::assertInstanceOf(DayAnswer::class, $answer);
        self::assertCount(1, $answer->records);
        self::assertSame(6, $answer->notUnderstood);
    }

    public function testDailySummariesBecomeHeartRates(): void
    {
        $day = static fn (string $day, ?int $resting, ?int $lowest, ?int $highest): array => [
            'calendarDate' => $day,
            'heartRate' => ['minValue' => $lowest, 'maxValue' => $highest, 'restingValue' => $resting],
            'stress' => [],
        ];
        $answer = $this->garmin([self::json(['data' => [
            $day('2026-12-14', 52, 44, 171),
            $day('2026-12-15', null, 47, 120),
            $day('2026-12-13', null, null, null),
            ['calendarDate' => '2026-12-12'],
            $day('2026-12-11', 52, null, 171),
            $day('soon', 52, 44, 171),
        ]])])->heartDays($this->days());

        self::assertEquals(new DayAnswer([
            Made::heartDay('2026-12-14', 52, 44, 171),
            Made::heartDay('2026-12-15', null, 47, 120),
        ], 2), $answer);
        self::assertSame(
            [self::API . '/usersummary-service/v2/dailysummaries?startDate=2026-11-16&endDate=2026-12-17'],
            $this->asked(),
        );
    }

    public function testDailySummariesBecomeCaloriesBurned(): void
    {
        $day = static fn (mixed $day, mixed $total, ?int $resting, ?int $active): array => [
            'calendarDate' => $day,
            'calories' => ['burnedResting' => $resting, 'burnedActive' => $active, 'burnedTotal' => $total],
        ];
        $answer = $this->garmin([self::json(['data' => [
            $day('2026-12-14', 2500.0, 2100, 400),
            $day('2026-12-15', 2100, 2100, null),
            $day('2026-12-13', 420, null, 420),
            $day('2026-12-12', null, null, null),
            ['calendarDate' => '2026-12-11'],
            $day('2026-12-10', null, 2100, 400),
            $day('2026-12-09', 300, 2100, 400),
            $day('soon', 2500, 2100, 400),
            'a day',
        ]])])->burnedDays($this->days());

        self::assertEquals(new DayAnswer([
            Made::burnedDay('2026-12-14', 2500, 400),
            Made::burnedDay('2026-12-15', 2100, 0),
        ], 4), $answer);
        self::assertSame(
            [self::API . '/usersummary-service/v2/dailysummaries?startDate=2026-11-16&endDate=2026-12-17'],
            $this->asked(),
        );
    }

    public function testVariabilityIsRead(): void
    {
        $night = static fn (string $day, ?int $average, string $status): array => [
            'calendarDate' => $day,
            'weeklyAvg' => 52,
            'lastNightAvg' => $average,
            'baseline' => ['lowUpper' => 44, 'balancedLow' => 48, 'balancedUpper' => 66, 'markerValue' => 0.4],
            'status' => $status,
        ];
        $answer = $this->garmin([self::json(['hrvSummaries' => [
            $night('2026-12-14', 61, 'BALANCED'),
            $night('2026-12-15', null, 'BALANCED'),
            $night('2026-12-13', 0, 'BALANCED'),
            [...$night('2026-12-12', 58, 'NONE'), 'baseline' => null, 'weeklyAvg' => null],
            ['calendarDate' => '2026-12-11'],
        ]])])->hrvNights($this->days());

        self::assertEquals(new DayAnswer([
            Made::hrvNight('2026-12-14', 61, HrvStatus::Balanced),
            Made::hrvNight('2026-12-12', 58),
        ], 2), $answer);
        self::assertSame([self::API . '/hrv-service/hrv/daily/2026-11-16/2026-12-17'], $this->asked());
    }

    public function testNoContentIsNoVariability(): void
    {
        $answer = $this->garmin([new MockResponse('', ['http_code' => 204])])->hrvNights($this->days());

        self::assertEquals(new DayAnswer([]), $answer);
    }

    public function testAnotherShapeIsAProblemOfItsKind(): void
    {
        $garmin = $this->garmin([self::json(['nights' => []]), self::json([]), self::json([]), self::json([])]);

        foreach (
            [
                'sleep' => $garmin->nights($this->days()),
                'heart rate' => $garmin->heartDays($this->days()),
                'heart rate variability' => $garmin->hrvNights($this->days()),
                'calories burned' => $garmin->burnedDays($this->days()),
            ] as $what => $answer
        ) {
            self::assertInstanceOf(GarminProblem::class, $answer);
            self::assertSame("Garmin answered something that is not about $what", $answer->message);
        }
    }

    /** @param list<MockResponse> $weights Garmin's answers, one after another */
    private function garmin(
        array $weights,
        ?MockResponse $connections = null,
        ?MockResponse $token = null,
    ): HttpGarmin {
        /** @param array<string, mixed> $options */
        $answer = function (
            string $method,
            string $url,
            array $options
        ) use (
            &$weights,
            $connections,
            $token,
        ): MockResponse {
            $this->requests[] = "$method $url";
            $headers = $options['normalized_headers'] ?? null;
            $sent = is_array($headers) && is_array($headers['authorization'] ?? null) ? $headers['authorization'] : [];
            $this->authorizations[] = is_string($sent[0] ?? null) ? substr($sent[0], strlen('Authorization: ')) : '';

            return match (true) {
                str_contains($url, '/connections/garmin/credential') => $connections ?? new MockResponse(
                    json_encode(['kind' => 'fields', 'fields' => ['key' => 'made-up-key']]),
                ),
                str_ends_with($url, '/token') => $token ?? new MockResponse("made-up-token\n"),
                default => array_shift($weights) ?? new MockResponse('', ['http_code' => 500]),
            };
        };
        $http = new MockHttpClient($answer);

        return new HttpGarmin(
            $http,
            new Connections($http, 'service-token', $this->clock, 'http://connections:8080'),
            $this->clock,
        );
    }

    private function days(): Days
    {
        return Days::recent(new DateTimeImmutable('2026-12-16T08:00:00Z'));
    }

    /** @return list<string> */
    private function tokensAskedFor(): array
    {
        return array_values(array_filter($this->requests, static fn (string $r): bool => str_ends_with($r, '/token')));
    }

    /** @return list<string> what Garmin was asked for, without the token */
    private function asked(): array
    {
        return array_values(array_map(
            static fn (string $r): string => substr($r, strlen('GET ')),
            array_filter($this->requests, static fn (string $r): bool => str_starts_with($r, 'GET ' . self::API)),
        ));
    }

    private static function json(mixed $body): MockResponse
    {
        return new MockResponse(json_encode($body));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function night(array $values = []): array
    {
        return [
            'id' => 1,
            'calendarDate' => '2026-12-15',
            'sleepTimeSeconds' => 25800,
            'napTimeSeconds' => 1200,
            'sleepStartTimestampGMT' => 1797285000000,
            'sleepEndTimestampGMT' => 1797312000000,
            'sleepStartTimestampLocal' => 1797288600000,
            'sleepEndTimestampLocal' => 1797315600000,
            'deepSleepSeconds' => 5400,
            'lightSleepSeconds' => 14400,
            'remSleepSeconds' => 6000,
            'awakeSleepSeconds' => 900,
            'avgHeartRate' => 51.0,
            'sleepScores' => ['overall' => ['value' => 81, 'qualifierKey' => 'GOOD']],
            ...$values,
        ];
    }

    /** @param list<array<string, mixed>> $metrics */
    private static function weight(array $metrics): MockResponse
    {
        return new MockResponse(json_encode([
            'dailyWeightSummaries' => array_map(
                static fn (array $metric): array => ['allWeightMetrics' => [$metric]],
                $metrics,
            ),
            'totalAverage' => ['weight' => null],
        ]));
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function metric(array $values): array
    {
        return [
            'bmi' => null,
            'bodyFat' => null,
            'bodyWater' => null,
            'muscleMass' => null,
            'boneMass' => null,
            'visceralFat' => null,
            ...$values,
        ];
    }
}
