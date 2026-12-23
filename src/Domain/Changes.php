<?php

declare(strict_types=1);

namespace App\Domain;

/** What the hub has to do to have what Garmin has: weigh-ins to add, to change and to remove. */
final readonly class Changes
{
    /**
     * @param list<Reading> $added
     * @param list<WeighIn> $changed each with its new reading
     * @param list<WeighIn> $removed
     */
    public function __construct(public array $added = [], public array $changed = [], public array $removed = [])
    {
    }

    /**
     * What Garmin has, against what the hub keeps of the same days. One gone from Garmin is removed, but only when
     * the answer can be trusted to be whole: not when Garmin gave nothing at all, or something not understood.
     *
     * @param list<WeighIn> $kept
     */
    public static function between(array $kept, Readings $garmin): self
    {
        $byKey = [];
        foreach ($kept as $weighIn) {
            $byKey[$weighIn->reading->key()] = $weighIn;
        }
        $added = [];
        $changed = [];
        foreach ($garmin->readings as $reading) {
            $known = $byKey[$reading->key()] ?? null;
            unset($byKey[$reading->key()]);
            if ($known === null) {
                $added[] = $reading;
            } elseif (!$known->reading->equals($reading)) {
                $changed[] = new WeighIn($known->id, $reading);
            }
        }
        $isWhole = $garmin->readings !== [] && $garmin->notUnderstood === 0;

        return new self($added, $changed, $isWhole ? array_values($byKey) : []);
    }

    public function none(): bool
    {
        return $this->added === [] && $this->changed === [] && $this->removed === [];
    }
}
