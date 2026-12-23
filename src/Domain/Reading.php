<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One time on the scale, as Garmin has it. Garmin gives no id, and no two readings share a time (to
 * the millisecond): the time says which one it is.
 */
final readonly class Reading
{
    /** @param Day $day the day where the owner was */
    public function __construct(
        public DateTimeImmutable $measuredAt,
        public Day $day,
        public Weight $weight,
        public BodyComposition $composition,
    ) {
    }

    /** Its time in milliseconds: what tells it from the others. */
    public function key(): string
    {
        return $this->measuredAt->format('Uv');
    }

    public function equals(self $other): bool
    {
        return $this->key() === $other->key()
            && $this->day->equals($other->day)
            && $this->weight->equals($other->weight)
            && $this->composition->equals($other->composition);
    }
}
