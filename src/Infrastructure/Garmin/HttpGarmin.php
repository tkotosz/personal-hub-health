<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

use App\Domain\Days;
use App\Domain\Garmin;
use App\Domain\GarminProblem;
use App\Domain\Readings;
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
        $path = sprintf('/weight-service/weight/range/%s/%s', $days->from->asString(), $days->to->asString());
        try {
            $response = $this->http->request('GET', self::API . $path, [
                'query' => ['includeAll' => 'true'],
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
        if ($status !== 200) {
            return self::passes("Garmin answered HTTP $status");
        }
        try {
            $readings = WeightAnswer::read(json_decode($body, true, 32, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            $readings = null;
        }

        return $readings ?? new GarminProblem(
            'Garmin answered something that is not about weight',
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
