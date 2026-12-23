<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** What a smart scale measures beside the weight, each part when it did: a weight entered by hand has none. */
final readonly class BodyComposition
{
    #[NoThrow]
    public function __construct(
        public ?float $bmi = null,
        public ?float $bodyFatPercent = null,
        public ?float $bodyWaterPercent = null,
        public ?int $muscleMassGrams = null,
        public ?int $boneMassGrams = null,
    ) {
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->bmi === $other->bmi
            && $this->bodyFatPercent === $other->bodyFatPercent
            && $this->bodyWaterPercent === $other->bodyWaterPercent
            && $this->muscleMassGrams === $other->muscleMassGrams
            && $this->boneMassGrams === $other->boneMassGrams;
    }
}
