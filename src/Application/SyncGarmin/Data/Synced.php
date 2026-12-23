<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Data;

/** The result: how each kind went. */
final readonly class Synced
{
    /** @param list<KindFollowed> $kinds */
    public function __construct(public array $kinds)
    {
    }
}
