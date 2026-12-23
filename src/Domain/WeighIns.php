<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where the weigh-ins are kept. It can be down, as a database can: that throws. */
interface WeighIns
{
    /**
     * Those of the days given, the oldest first.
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
