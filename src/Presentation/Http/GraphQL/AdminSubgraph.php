<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AskSync\AskSync;
use App\Application\AskSync\Data\SyncWish;
use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ListWeighIns;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Application\ShowTrend\Data\PeriodLength;
use App\Application\ShowTrend\Data\TrendQuery;
use App\Application\ShowTrend\ReadModel\Period;
use App\Application\ShowTrend\ShowTrend;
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
 * needs one resolved by running a use case. Masses go out in kilograms. A store that is down (a
 * `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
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
        $first = Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null);
        $page = $this->pipelines->run(ListWeighIns::class, new WeighInsQuery(
            max(1, min(100, $first)),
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
        $by = match ($args['by'] ?? null) {
            'DAY' => PeriodLength::Day,
            'MONTH' => PeriodLength::Month,
            default => PeriodLength::Week,
        };
        $trend = $this->pipelines->run(
            ShowTrend::class,
            new TrendQuery($by, self::timeOf($args, 'from'), self::timeOf($args, 'to')),
        );
        if ($trend instanceof BrokenPipe) {
            throw new RuntimeException('The trend could not be read', 0, $trend->exception);
        }

        return array_map(self::point(...), $trend->periods);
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
            'historyRead' => $status->historyRead,
            'syncAsked' => $status->asked,
        ];
    }

    private static function kilograms(int|float|null $grams): ?float
    {
        return $grams === null ? null : round($grams / 1000, 3);
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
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
