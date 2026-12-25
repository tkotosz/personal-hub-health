<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where the weigh-ins are kept. It can be down, as a database can: that throws. */
interface WeighIns
{
    /**
     * Those of the days given that came from Garmin, the oldest first. Imported ones are left out: Garmin does not
     * have them, so following it must not change or remove them.
     *
     * @return list<WeighIn>
     * @throws RuntimeException the store is down
     */
    public function of(Days $days): array;

    /**
     * Makes the changes, all or none. Announced, each has its event (`health.weight.recorded`, `.changed`,
     * `.removed`) saved with it.
     *
     * @throws RuntimeException the store is down
     */
    public function apply(Changes $changes, bool $announce): void;
}
