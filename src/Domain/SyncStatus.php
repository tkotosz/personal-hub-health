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
     * @param list<Kind> $historiesRead the kinds whose whole history came in once
     * @param bool $asked whether a sync was asked for and has not run yet
     * @param bool $historyAsked whether the one asked for is of the whole history
     */
    public function __construct(
        public ?DateTimeImmutable $lastSyncAt = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $failingSince = null,
        public ?GarminProblem $problem = null,
        public array $historiesRead = [],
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

    /** Whether everything Garmin has came in once. */
    public function historyRead(): bool
    {
        return count($this->historiesRead) === count(Kind::cases());
    }

    public function hasHistoryOf(Kind $kind): bool
    {
        return in_array($kind, $this->historiesRead, true);
    }

    public function wantsHistoryOf(Kind $kind): bool
    {
        return $this->historyAsked || !$this->hasHistoryOf($kind);
    }

    /** A sync that brought in every kind. */
    public function succeeded(DateTimeImmutable $at): self
    {
        return new self($at, $at, historiesRead: Kind::cases());
    }

    /** @param list<Kind> $cameIn the kinds that came in all the same */
    public function failed(GarminProblem $problem, DateTimeImmutable $at, array $cameIn = []): self
    {
        return new self(
            $at,
            $this->lastSuccessAt,
            $this->failingSince ?? $at,
            $problem,
            array_values(array_filter(
                Kind::cases(),
                fn (Kind $kind): bool => $this->hasHistoryOf($kind) || in_array($kind, $cameIn, true),
            )),
        );
    }
}
