<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A person's weight in whole grams: more than nothing, at most 700 kg. */
final readonly class Weight
{
    public const int MAX_GRAMS = 700_000;

    #[NoThrow]
    private function __construct(private int $grams)
    {
    }

    #[NoThrow]
    public static function fromGrams(int $grams): self|InvalidValue
    {
        return $grams < 1 || $grams > self::MAX_GRAMS ? new InvalidValue('weight') : new self($grams);
    }

    #[NoThrow]
    public function grams(): int
    {
        return $this->grams;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->grams === $other->grams;
    }
}
