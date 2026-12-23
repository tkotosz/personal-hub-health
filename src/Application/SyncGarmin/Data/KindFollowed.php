<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Data;

use App\Domain\GarminProblem;
use App\Domain\Kind;

/** How following one kind went: how much changed in the hub, or why nothing came. */
final readonly class KindFollowed
{
    public function __construct(
        public Kind $kind,
        public int $added = 0,
        public int $changed = 0,
        public int $removed = 0,
        public int $notUnderstood = 0,
        public ?GarminProblem $problem = null,
    ) {
    }
}
