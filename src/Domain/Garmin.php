<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's Garmin account, only read. A problem out there is an answer, not an exception. */
interface Garmin
{
    public function readings(Days $days): Readings|GarminProblem;

    /** @return DayAnswer<Night>|GarminProblem */
    public function nights(Days $days): DayAnswer|GarminProblem;

    /** @return DayAnswer<HeartDay>|GarminProblem */
    public function heartDays(Days $days): DayAnswer|GarminProblem;

    /** @return DayAnswer<HrvNight>|GarminProblem */
    public function hrvNights(Days $days): DayAnswer|GarminProblem;

    /** @return DayAnswer<BurnedDay>|GarminProblem */
    public function burnedDays(Days $days): DayAnswer|GarminProblem;
}
