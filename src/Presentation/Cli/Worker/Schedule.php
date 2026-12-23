<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Application\SyncWeighIns\Data\Synced;
use App\Application\SyncWeighIns\Data\SyncNow;
use App\Application\SyncWeighIns\SyncWeighIns;
use App\Domain\GarminProblem;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's schedule, looked at every few seconds: Garmin followed when it is due or was asked for. A
 * problem out there is no failed run: the status keeps it, and it is logged as a warning. What is logged
 * says how many, never a weight.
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
            $this->log($this->pipelines->run(SyncWeighIns::class, new SyncNow()));
        }
    }

    private function log(Synced|BrokenPipe $result): void
    {
        if ($result instanceof BrokenPipe) {
            $this->broke($result);
        } elseif ($result->answer instanceof GarminProblem) {
            $this->logger->warning('Garmin was not followed: {problem}', ['problem' => $result->answer->message]);
        } else {
            if ($result->answer->notUnderstood > 0) {
                $this->logger->warning('Garmin sent weigh-ins that were not understood', [
                    'count' => $result->answer->notUnderstood,
                ]);
            }
            $this->logger->info('Garmin followed', [
                'added' => count($result->changes->added),
                'changed' => count($result->changes->changed),
                'removed' => count($result->changes->removed),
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
