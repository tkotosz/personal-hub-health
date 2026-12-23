<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Application\SyncGarmin\Data\Synced;
use App\Application\SyncGarmin\Data\SyncNow;
use App\Application\SyncGarmin\SyncGarmin;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's schedule, looked at every few seconds: Garmin followed when it is due or was asked for. A
 * problem out there is no failed run: the status keeps it, and it is logged as a warning. What is logged
 * says how many, never a measurement.
 */
final class Schedule
{
    private const int LOOK_EVERY_SECONDS = 15;

    private ?int $lastLook = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function look(): void
    {
        $now = $this->clock->now();
        if ($this->lastLook !== null && $now->getTimestamp() - $this->lastLook < self::LOOK_EVERY_SECONDS) {
            return;
        }
        $this->lastLook = $now->getTimestamp();
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            $this->broke($status);
        } elseif ($status->isDueAt($now)) {
            $this->log($this->pipelines->run(SyncGarmin::class, new SyncNow()));
        }
    }

    private function log(Synced|BrokenPipe $result): void
    {
        if ($result instanceof BrokenPipe) {
            $this->broke($result);

            return;
        }
        foreach ($result->kinds as $followed) {
            $kind = $followed->kind->value;
            if ($followed->problem !== null) {
                $this->logger->warning('Garmin was not followed: {problem}', [
                    'kind' => $kind,
                    'problem' => $followed->problem->message,
                ]);
                continue;
            }
            if ($followed->notUnderstood > 0) {
                $this->logger->warning('Garmin sent something that was not understood', [
                    'kind' => $kind,
                    'count' => $followed->notUnderstood,
                ]);
            }
            $this->logger->info('Garmin followed', [
                'kind' => $kind,
                'added' => $followed->added,
                'changed' => $followed->changed,
                'removed' => $followed->removed,
            ]);
        }
    }

    private function broke(BrokenPipe $broken): void
    {
        $this->logger->error('Following Garmin failed: {message}', [
            'message' => $broken->exception->getMessage(),
            'exception' => $broken->exception,
        ]);
    }
}
