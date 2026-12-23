<?php

declare(strict_types=1);

namespace App\Infrastructure\Garmin;

/** What Garmin answered, as JSON gives it; null when it said it has nothing (HTTP 204). */
final readonly class Answered
{
    public function __construct(public mixed $body)
    {
    }
}
