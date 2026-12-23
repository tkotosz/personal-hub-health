<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Component;

use App\Application\SyncGarmin\Data\Followed;
use App\Application\SyncGarmin\Data\KindFollowed;
use App\Application\SyncGarmin\Data\Synced;
use App\Domain\GarminProblem;
use App\Domain\Kind;
use App\Domain\Notices;
use App\Domain\SyncState;

/** How it went, kept; the owner told of a problem only they can solve. */
final readonly class KeepStatus
{
    public function __construct(private SyncState $state, private Notices $notices)
    {
    }

    public function __invoke(Followed $followed): Synced
    {
        $started = $followed->started;
        $problem = self::problem($followed->kinds);
        if ($problem === null) {
            $status = $started->before->succeeded($started->at);
        } else {
            $status = $started->before->failed($problem, $started->at, self::kinds($followed->kinds, false));
            if ($problem->ownerMustAct) {
                $this->notices->tell($problem, $status->failingSince ?? $started->at);
            }
        }
        $this->state->finish($status, $started->at);

        return new Synced($followed->kinds);
    }

    /**
     * What is wrong, in one: the owner's to solve before the others, and naming the kinds it is about when some
     * came in all the same.
     *
     * @param list<KindFollowed> $followed
     */
    private static function problem(array $followed): ?GarminProblem
    {
        $problem = null;
        foreach ($followed as $kind) {
            if ($kind->problem !== null && ($problem === null || $kind->problem->ownerMustAct)) {
                $problem = $kind->problem;
            }
        }
        $failed = self::kinds($followed, true);
        if ($problem === null || count($failed) === count($followed)) {
            return $problem;
        }
        $names = implode(', ', array_map(static fn (Kind $kind): string => $kind->label(), $failed));

        return new GarminProblem("$problem->message (for: $names)", $problem->whatToDo, $problem->ownerMustAct);
    }

    /**
     * @param list<KindFollowed> $followed
     * @return list<Kind> those that failed, or those that came in
     */
    private static function kinds(array $followed, bool $failed): array
    {
        return array_values(array_map(
            static fn (KindFollowed $kind): Kind => $kind->kind,
            array_filter($followed, static fn (KindFollowed $kind): bool => ($kind->problem !== null) === $failed),
        ));
    }
}
