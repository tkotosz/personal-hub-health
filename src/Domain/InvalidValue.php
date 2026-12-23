<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A value that is not what it should be: a weight nobody has, a text that is no day. */
final readonly class InvalidValue implements DomainError
{
    #[NoThrow]
    public function __construct(public string $what)
    {
    }
}
