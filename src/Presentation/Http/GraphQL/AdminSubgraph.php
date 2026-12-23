<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AskSync\AskSync;
use App\Application\AskSync\Data\SyncWish;
use App\Application\ListHeartDays\Data\HeartDaysQuery;
use App\Application\ListHeartDays\ListHeartDays;
use App\Application\ListHeartDays\ReadModel\ListedHeartDay;
use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ListNights;
use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ListWeighIns;
use App\Application\ShowBurned\Data\BurnedQuery;
use App\Application\ShowBurned\ReadModel\BurnedOn;
use App\Application\ShowBurned\ShowBurned;
use App\Application\ShowHeartTrend\Data\HeartTrendQuery;
use App\Application\ShowHeartTrend\ReadModel\HeartPeriod;
use App\Application\ShowHeartTrend\ShowHeartTrend;
use App\Application\ShowSleepTrend\Data\SleepTrendQuery;
use App\Application\ShowSleepTrend\ReadModel\SleepPeriod;
use App\Application\ShowSleepTrend\ShowSleepTrend;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ShowTrend;
use App\Domain\Day;
use App\Domain\Night;
use App\Domain\SyncStatus;
use App\Domain\WeighIn;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use GraphQL\Error\UserError;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Masses go out in kilograms, lengths of sleep in
 * minutes. A store that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    /** The most days of calories burned in one answer. */
    private const int BURNED_DAYS = 400;

    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.weighIns' => fn (mixed $root, array $args): array => $this->weighIns($args),
                'Query.weightTrend' => fn (mixed $root, array $args): array => $this->trend($args),
                'Query.nights' => fn (mixed $root, array $args): array => $this->nights($args),
                'Query.sleepTrend' => fn (mixed $root, array $args): array => $this->sleepTrend($args),
                'Query.heartDays' => fn (mixed $root, array $args): array => $this->heartDays($args),
                'Query.heartTrend' => fn (mixed $root, array $args): array => $this->heartTrend($args),
                'Query.burnedDays' => fn (mixed $root, array $args): array => $this->burnedDays($args),
                'Query.healthStatus' => fn (): array => $this->status(),
                'Mutation.syncHealth' => fn (mixed $root, array $args): array => $this->sync($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function weighIns(array $args): array
    {
        $page = $this->pipelines->run(ListWeighIns::class, new WeighInsQuery(
            self::first($args),
            Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null),
            self::timeOf($args, 'from'),
            self::timeOf($args, 'to'),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The weigh-ins could not be read', 0, $page->exception);
        }
        $last = $page->weighIns === [] ? null : $page->weighIns[array_key_last($page->weighIns)];

        return [
            'nodes' => array_map(self::weighIn(...), $page->weighIns),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last->id),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function trend(array $args): array
    {
        $trend = $this->pipelines->run(
            ShowTrend::class,
            new TrendQuery(self::by($args), self::timeOf($args, 'from'), self::timeOf($args, 'to')),
        );
        if ($trend instanceof BrokenPipe) {
            throw new RuntimeException('The trend could not be read', 0, $trend->exception);
        }

        return array_map(self::point(...), $trend->periods);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function nights(array $args): array
    {
        $page = $this->pipelines->run(ListNights::class, new NightsQuery(
            self::first($args),
            self::afterDay($args),
            self::dayOf($args, 'from'),
            self::dayOf($args, 'to'),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The nights could not be read', 0, $page->exception);
        }
        $last = $page->nights === [] ? null : $page->nights[array_key_last($page->nights)]->day();

        return self::page(array_map(self::night(...), $page->nights), $page->hasNextPage, $last, $page->totalCount);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function heartDays(array $args): array
    {
        $page = $this->pipelines->run(ListHeartDays::class, new HeartDaysQuery(
            self::first($args),
            self::afterDay($args),
            self::dayOf($args, 'from'),
            self::dayOf($args, 'to'),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The heart rates could not be read', 0, $page->exception);
        }
        $last = $page->days === [] ? null : $page->days[array_key_last($page->days)]->heartRate->day();

        return self::page(array_map(self::heartDay(...), $page->days), $page->hasNextPage, $last, $page->totalCount);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function sleepTrend(array $args): array
    {
        $trend = $this->pipelines->run(
            ShowSleepTrend::class,
            new SleepTrendQuery(self::by($args), self::dayOf($args, 'from'), self::dayOf($args, 'to')),
        );
        if ($trend instanceof BrokenPipe) {
            throw new RuntimeException('The sleep trend could not be read', 0, $trend->exception);
        }

        return array_map(self::sleepPoint(...), $trend->periods);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function heartTrend(array $args): array
    {
        $trend = $this->pipelines->run(
            ShowHeartTrend::class,
            new HeartTrendQuery(self::by($args), self::dayOf($args, 'from'), self::dayOf($args, 'to')),
        );
        if ($trend instanceof BrokenPipe) {
            throw new RuntimeException('The heart rate trend could not be read', 0, $trend->exception);
        }

        return array_map(self::heartPoint(...), $trend->periods);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function burnedDays(array $args): array
    {
        [$from, $through] = [self::dayOf($args, 'from'), self::dayOf($args, 'through')];
        if ($from === null || $through === null || $through->isBefore($from)) {
            throw new UserError('`from` is a day (2026-12-21) and `through` the same day or a later one');
        }
        if ($from->plus(self::BURNED_DAYS)->isBefore($through->plus(1))) {
            throw new UserError('At most ' . self::BURNED_DAYS . ' days at once');
        }
        $course = $this->pipelines->run(ShowBurned::class, new BurnedQuery($from, $through));
        if ($course instanceof BrokenPipe) {
            throw new RuntimeException('The calories burned could not be read', 0, $course->exception);
        }

        return array_map(static fn (BurnedOn $on): array => [
            'day' => $on->day->asString(),
            'total' => $on->burned?->total,
            'resting' => $on->burned?->resting(),
            'active' => $on->burned?->active,
            'usual' => $on->usual === null ? null : (int) round($on->usual),
        ], $course->days);
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The status could not be read', 0, $status->exception);
        }

        return self::statusFields($status);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function sync(array $args): array
    {
        $status = $this->pipelines->run(AskSync::class, new SyncWish(($args['wholeHistory'] ?? false) === true));
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The sync could not be asked for', 0, $status->exception);
        }

        return ['status' => self::statusFields($status), 'userErrors' => []];
    }

    /** @return array<string, mixed> */
    private static function weighIn(WeighIn $weighIn): array
    {
        $reading = $weighIn->reading;
        $body = $reading->composition;

        return [
            'id' => $weighIn->id,
            'measuredAt' => self::time($reading->measuredAt),
            'day' => $reading->day->asString(),
            'weightKilograms' => self::kilograms($reading->weight->grams()),
            'bmi' => $body->bmi,
            'bodyFatPercent' => $body->bodyFatPercent,
            'bodyWaterPercent' => $body->bodyWaterPercent,
            'muscleMassKilograms' => self::kilograms($body->muscleMassGrams),
            'boneMassKilograms' => self::kilograms($body->boneMassGrams),
        ];
    }

    /** @return array<string, mixed> */
    private static function point(Period $period): array
    {
        return [
            'startsOn' => $period->startsOn->asString(),
            'count' => $period->count,
            'averageKilograms' => self::kilograms($period->averageGrams),
            'lowestKilograms' => self::kilograms($period->lowestGrams),
            'highestKilograms' => self::kilograms($period->highestGrams),
            'bodyFatPercent' => $period->bodyFatPercent === null ? null : round($period->bodyFatPercent, 2),
            'muscleMassKilograms' => self::kilograms($period->muscleMassGrams),
        ];
    }

    /** @return array<string, mixed> */
    private static function night(Night $night): array
    {
        return [
            'id' => $night->day()->asString(),
            'day' => $night->day()->asString(),
            'startedAt' => self::time($night->startedAt),
            'endedAt' => self::time($night->endedAt),
            'bedtime' => $night->bedtime,
            'wakeTime' => $night->wakeTime,
            'asleepMinutes' => self::minutes($night->asleepSeconds),
            'napMinutes' => self::minutes($night->napSeconds),
            'deepMinutes' => self::minutes($night->phases?->deepSeconds),
            'lightMinutes' => self::minutes($night->phases?->lightSeconds),
            'remMinutes' => self::minutes($night->phases?->remSeconds),
            'awakeMinutes' => self::minutes($night->phases?->awakeSeconds),
            'score' => $night->score,
            'averageHeartRate' => $night->averageHeartRate,
        ];
    }

    /** @return array<string, mixed> */
    private static function sleepPoint(SleepPeriod $period): array
    {
        return [
            'startsOn' => $period->startsOn->asString(),
            'count' => $period->count,
            'averageMinutes' => self::minutes($period->averageSeconds),
            'shortestMinutes' => self::minutes($period->shortestSeconds),
            'longestMinutes' => self::minutes($period->longestSeconds),
            'deepMinutes' => self::minutes($period->deepSeconds),
            'lightMinutes' => self::minutes($period->lightSeconds),
            'remMinutes' => self::minutes($period->remSeconds),
            'awakeMinutes' => self::minutes($period->awakeSeconds),
            'score' => self::tenths($period->score),
            'averageHeartRate' => self::tenths($period->heartRate),
        ];
    }

    /** @return array<string, mixed> */
    private static function heartDay(ListedHeartDay $listed): array
    {
        $day = $listed->heartRate;
        $hrv = $listed->hrv;

        return [
            'id' => $day->day()->asString(),
            'day' => $day->day()->asString(),
            'resting' => $day->resting,
            'lowest' => $day->lowest,
            'highest' => $day->highest,
            'hrv' => $hrv === null ? null : [
                'lastNight' => $hrv->lastNight,
                'weekly' => $hrv->weekly,
                'usualFrom' => $hrv->usualFrom,
                'usualTo' => $hrv->usualTo,
                'status' => $hrv->status?->value,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function heartPoint(HeartPeriod $period): array
    {
        return [
            'startsOn' => $period->startsOn->asString(),
            'count' => $period->count,
            'averageResting' => self::tenths($period->averageResting),
            'lowestResting' => $period->lowestResting,
            'highestResting' => $period->highestResting,
            'averageHrv' => self::tenths($period->averageHrv),
        ];
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param ?Day $last the last one's day, which is the cursor (the SDK's holds a UUID)
     * @return array<string, mixed>
     */
    private static function page(array $nodes, bool $hasNextPage, ?Day $last, int $totalCount): array
    {
        return [
            'nodes' => $nodes,
            'pageInfo' => ['hasNextPage' => $hasNextPage, 'endCursor' => $last?->asString()],
            'totalCount' => $totalCount,
        ];
    }

    /** @return array<string, mixed> */
    private static function statusFields(SyncStatus $status): array
    {
        return [
            'lastSyncAt' => self::time($status->lastSyncAt),
            'lastSuccessAt' => self::time($status->lastSuccessAt),
            'failingSince' => self::time($status->failingSince),
            'problem' => $status->problem === null ? null : [
                'message' => $status->problem->message,
                'whatToDo' => $status->problem->whatToDo,
                'ownerMustAct' => $status->problem->ownerMustAct,
            ],
            'historyRead' => $status->historyRead(),
            'syncAsked' => $status->asked,
        ];
    }

    private static function minutes(int|float|null $seconds): ?int
    {
        return $seconds === null ? null : (int) round($seconds / 60);
    }

    private static function tenths(?float $value): ?float
    {
        return $value === null ? null : round($value, 1);
    }

    private static function kilograms(int|float|null $grams): ?float
    {
        return $grams === null ? null : round($grams / 1000, 3);
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<string, mixed> $args
     * @return int<1, 100>
     */
    private static function first(array $args): int
    {
        return max(1, min(100, Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null)));
    }

    /** @param array<string, mixed> $args */
    private static function by(array $args): PeriodLength
    {
        return match ($args['by'] ?? null) {
            'DAY' => PeriodLength::Day,
            'MONTH' => PeriodLength::Month,
            default => PeriodLength::Week,
        };
    }

    /** @param array<string, mixed> $args */
    private static function afterDay(array $args): ?Day
    {
        $cursor = $args['after'] ?? null;
        if (!is_string($cursor)) {
            return null;
        }
        $day = Day::from($cursor);

        return $day instanceof Day ? $day : throw new UserError('`after` is not a cursor of this list');
    }

    /** @param array<string, mixed> $args */
    private static function dayOf(array $args, string $name): ?Day
    {
        $value = $args[$name] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $day = Day::from($value);

        return $day instanceof Day ? $day : throw new UserError("`$name` is not a day (2026-12-21)");
    }

    /** @param array<string, mixed> $args */
    private static function timeOf(array $args, string $name): ?DateTimeImmutable
    {
        $value = $args[$name] ?? null;
        if (!is_string($value)) {
            return null;
        }
        try {
            return new SafeDateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Exception) {
            throw new UserError("`$name` is not a time (2026-12-21T06:30:00.000Z)");
        }
    }
}
