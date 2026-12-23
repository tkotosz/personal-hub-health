<?php

declare(strict_types=1);

namespace App\Application\SyncWeighIns\Component;

use App\Application\SyncWeighIns\Data\Followed;
use App\Application\SyncWeighIns\Data\Synced;
use App\Domain\GarminProblem;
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
        $asked = $followed->asked;
        $answer = $asked->answer;
        if ($answer instanceof GarminProblem) {
            $status = $asked->before->failed($answer, $asked->startedAt);
            if ($answer->ownerMustAct) {
                $this->notices->tell($answer, $status->failingSince ?? $asked->startedAt);
            }
        } else {
            $status = $asked->before->succeeded($asked->startedAt);
        }
        $this->state->finish($status, $asked->startedAt);

        return new Synced($followed->changes, $answer);
    }
}
