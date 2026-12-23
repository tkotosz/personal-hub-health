<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `health_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the weigh-ins, nights and days
 * kept, and whether following Garmin fails.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP health_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE health_outbox_pending gauge',
            'health_outbox_pending ' . $this->count('outbox'),
            '# HELP health_weigh_ins Weigh-ins kept.',
            '# TYPE health_weigh_ins gauge',
            'health_weigh_ins ' . $this->count('weigh_ins'),
            '# HELP health_nights Nights kept.',
            '# TYPE health_nights gauge',
            'health_nights ' . $this->count('nights'),
            '# HELP health_heart_days Days kept with their heart rate.',
            '# TYPE health_heart_days gauge',
            'health_heart_days ' . $this->count('heart_days'),
            '# HELP health_burned_days Days kept with the calories burned.',
            '# TYPE health_burned_days gauge',
            'health_burned_days ' . $this->count('burned_days'),
            '# HELP health_sync_failing Whether the last sync with Garmin failed (1) or not (0).',
            '# TYPE health_sync_failing gauge',
            'health_sync_failing ' . $this->count('sync_state WHERE problem IS NOT NULL'),
        ]) . "\n";
    }

    /** @param 'outbox'|'weigh_ins'|'nights'|'heart_days'|'burned_days'|'sync_state WHERE problem IS NOT NULL' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
