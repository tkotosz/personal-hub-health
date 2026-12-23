<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** How following Garmin goes: the last tries, what is wrong, and whether another one was asked for. */
final readonly class SyncStatus
{
    private const int EVERY_SECONDS = 3600;
    private const int AFTER_A_PROBLEM_SECONDS = 900;

    /**
     * @param bool $historyRead whether the whole history came in once
     * @param bool $asked whether a sync was asked for and has not run yet
     * @param bool $historyAsked whether the one asked for is of the whole history
     */
    public function __construct(
        public ?DateTimeImmutable $lastSyncAt = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $failingSince = null,
        public ?GarminProblem $problem = null,
        public bool $historyRead = false,
        public bool $asked = false,
        public bool $historyAsked = false,
    ) {
    }

    /** Once an hour; a quarter of an hour after a problem, so that a key granted is soon used; at once when asked. */
    public function isDueAt(DateTimeImmutable $now): bool
    {
        if ($this->asked || $this->lastSyncAt === null) {
            return true;
        }
        $wait = $this->problem === null ? self::EVERY_SECONDS : self::AFTER_A_PROBLEM_SECONDS;

        return $now->getTimestamp() - $this->lastSyncAt->getTimestamp() >= $wait;
    }

    public function wantsHistory(): bool
    {
        return !$this->historyRead || $this->historyAsked;
    }

    public function succeeded(DateTimeImmutable $at): self
    {
        return new self($at, $at, historyRead: true);
    }

    public function failed(GarminProblem $problem, DateTimeImmutable $at): self
    {
        return new self($at, $this->lastSuccessAt, $this->failingSince ?? $at, $problem, $this->historyRead);
    }
}
