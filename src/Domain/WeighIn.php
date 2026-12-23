<?php

declare(strict_types=1);

namespace App\Domain;

/** A weigh-in the hub keeps: a reading, with the hub's id for it. */
final readonly class WeighIn
{
    /** @param non-empty-string $id a UUIDv7, given by the store */
    public function __construct(public string $id, public Reading $reading)
    {
    }
}
