<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\DayAnswer;
use App\Domain\DayRecord;
use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Domain\Readings;
use Closure;
use JsonException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Garmin Connect's Personal API (https://personal.connectapi.garmin.com), only read. The owner's key (the
 * `garmin` connection granted to health) is exchanged for an access token, which lives a day and is kept in
 * memory for half of one. Key and token travel in headers: give it an HTTP client without a logger.
 */
final class HttpGarmin implements Garmin
{
    private const string PROVIDER = 'garmin';
    private const string API = 'https://personal.connectapi.garmin.com';
    private const string TOKEN_PATH = '/personalapitoken-service/personal-api/personal-api-key/token';
    private const int KEEP_TOKEN_SECONDS = 43_200;
    /** The most days of sleep in one answer: 31 works, 60 is refused (HTTP 400). */
    private const int SLEEP_DAYS = 31;
    /** The daily summaries and the heart rate variability come for a year at a time. */
    private const int DAILY_DAYS = 365;
    private const int NOTHING_BEFORE_DAYS = 365;

    /** @var array{key: string, token: string, until: int}|null the token, the key it was made with, and until when it is used */
    private ?array $kept = null;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly Connections $connections,
        private readonly ClockInterface $clock,
    ) {
    }

    public function readings(Days $days): Readings|GarminProblem
    {
        $token = $this->token();
        if ($token instanceof GarminProblem) {
            return $token;
        }
        $answer = $this->ask($token, sprintf(
            '/weight-service/weight/range/%s/%s',
            $days->from->asString(),
            $days->to->asString(),
        ), ['includeAll' => 'true']);

        return $answer instanceof GarminProblem
            ? $answer
            : WeightAnswer::read($answer->body) ?? self::somethingElse(Kind::Weight);
    }

    public function nights(Days $days): DayAnswer|GarminProblem
    {
        return $this->daily(
            Kind::Sleep,
            $days,
            self::SLEEP_DAYS,
            static fn (Days $span): array => ['/sleep-service/sleep/dailySleepSummariesByDate', self::range($span)],
            SleepAnswer::read(...),
        );
    }

    public function heartDays(Days $days): DayAnswer|GarminProblem
    {
        return $this->daily(
            Kind::HeartRate,
            $days,
            self::DAILY_DAYS,
            static fn (Days $span): array => ['/usersummary-service/v2/dailysummaries', self::range($span)],
            HeartRateAnswer::read(...),
        );
    }

    public function hrvNights(Days $days): DayAnswer|GarminProblem
    {
        return $this->daily(
            Kind::Hrv,
            $days,
            self::DAILY_DAYS,
            static fn (Days $span): array => [
                sprintf('/hrv-service/hrv/daily/%s/%s', $span->from->asString(), $span->to->asString()),
                [],
            ],
            HrvAnswer::read(...),
        );
    }

    public function burnedDays(Days $days): DayAnswer|GarminProblem
    {
        return $this->daily(
            Kind::Calories,
            $days,
            self::DAILY_DAYS,
            static fn (Days $span): array => ['/usersummary-service/v2/dailysummaries', self::range($span)],
            BurnedAnswer::read(...),
        );
    }

    /**
     * What Garmin gives only for so many days at a time, asked for span by span from the newest, until about a
     * year in a row had nothing: the history starts after that. One span that fails fails the whole.
     *
     * @template T of DayRecord
     * @param positive-int $length the most days Garmin gives at a time
     * @param Closure(Days): array{string, array<string, string>} $request the path and the query for a span
     * @param Closure(mixed): (DayAnswer<T>|null) $read
     * @return DayAnswer<T>|GarminProblem
     */
    private function daily(
        Kind $kind,
        Days $days,
        int $length,
        Closure $request,
        Closure $read,
    ): DayAnswer|GarminProblem {
        $token = $this->token();
        if ($token instanceof GarminProblem) {
            return $token;
        }
        $records = [];
        $notUnderstood = 0;
        $emptyDays = 0;
        foreach ($days->spans($length) as $span) {
            $answer = $this->ask($token, ...$request($span));
            if ($answer instanceof GarminProblem) {
                return $answer;
            }
            $given = $read($answer->body);
            if ($given === null) {
                return self::somethingElse($kind);
            }
            $records = [...$given->records, ...$records];
            $notUnderstood += $given->notUnderstood;
            $emptyDays = $given->records === [] && $given->notUnderstood === 0 ? $emptyDays + $length : 0;
            if ($emptyDays >= self::NOTHING_BEFORE_DAYS) {
                break;
            }
        }

        return new DayAnswer($records, $notUnderstood);
    }

    /** @param array<string, string> $query */
    private function ask(string $token, string $path, array $query): Answered|GarminProblem
    {
        try {
            $response = $this->http->request('GET', self::API . $path, [
                'query' => $query,
                'headers' => ['Authorization' => "Bearer $token", 'Accept' => 'application/json'],
                'timeout' => 60,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            return self::passes('Garmin did not answer');
        }
        if ($status === 401 || $status === 403) {
            $this->kept = null; // the next sync takes a new token
        }
        if ($status === 204) {
            return new Answered(null);
        }
        if ($status !== 200) {
            return self::passes("Garmin answered HTTP $status");
        }
        try {
            return new Answered(json_decode($body, true, 32, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return new Answered('no JSON');
        }
    }

    /** @return array<string, string> */
    private static function range(Days $days): array
    {
        return ['startDate' => $days->from->asString(), 'endDate' => $days->to->asString()];
    }

    private static function somethingElse(Kind $kind): GarminProblem
    {
        return new GarminProblem(
            "Garmin answered something that is not about {$kind->label()}",
            'If it keeps failing, Garmin changed its API: the health service needs a look.',
        );
    }

    private function token(): string|GarminProblem
    {
        try {
            $key = trim($this->connections->credential(self::PROVIDER)->fields['key'] ?? '');
        } catch (NoCredential $missing) {
            return new GarminProblem(
                "No Garmin key for health ($missing->reason)",
                'Grant the Garmin connection to health on the Connections screen.',
                true,
            );
        } catch (ConnectionsUnavailable) {
            return self::passes('connections did not answer');
        }
        $now = $this->clock->now()->getTimestamp();
        if ($this->kept !== null && $this->kept['key'] === $key && $this->kept['until'] > $now) {
            return $this->kept['token'];
        }
        try {
            $response = $this->http->request('POST', self::API . self::TOKEN_PATH, [
                'headers' => ['Authorization' => "ApiKey $key", 'Accept' => '*/*'],
                'timeout' => 30,
            ]);
            $status = $response->getStatusCode();
            $token = trim($response->getContent(false));
        } catch (ExceptionInterface) {
            return self::passes('Garmin did not answer');
        }
        if ($status === 401 || $status === 403) {
            $this->connections->forget(self::PROVIDER);

            return new GarminProblem(
                "Garmin refused the key (HTTP $status)",
                'It may have expired or been deleted: make a new Personal API key in Garmin Connect and enter it on'
                . ' the Connections screen.',
                true,
            );
        }
        if ($status !== 200 || $token === '') {
            return self::passes("Garmin gave no token (HTTP $status)");
        }
        $this->kept = ['key' => $key, 'token' => $token, 'until' => $now + self::KEEP_TOKEN_SECONDS];

        return $token;
    }

    private static function passes(string $message): GarminProblem
    {
        return new GarminProblem($message, 'Nothing, if it passes: the next sync tries again.');
    }
}
