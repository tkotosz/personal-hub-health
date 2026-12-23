<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** How a night went, in seconds. */
final readonly class SleepPhases
{
    #[NoThrow]
    public function __construct(
        public int $deepSeconds,
        public int $lightSeconds,
        public int $remSeconds,
        public int $awakeSeconds,
    ) {
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->deepSeconds === $other->deepSeconds
            && $this->lightSeconds === $other->lightSeconds
            && $this->remSeconds === $other->remSeconds
            && $this->awakeSeconds === $other->awakeSeconds;
    }
}
