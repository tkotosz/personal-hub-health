<?php

declare(strict_types=1);

namespace App\Application\SyncGarmin\Data;

/** Every kind followed, with the start of it. */
final readonly class Followed
{
    /** @param list<KindFollowed> $kinds */
    public function __construct(public Started $started, public array $kinds)
    {
    }
}
