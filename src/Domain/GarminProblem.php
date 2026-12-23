<?php

declare(strict_types=1);

namespace App\Domain;

/** Why Garmin gave nothing this time, what to do about it, and whether only the owner can. */
final readonly class GarminProblem
{
    public function __construct(public string $message, public string $whatToDo, public bool $ownerMustAct = false)
    {
    }
}
