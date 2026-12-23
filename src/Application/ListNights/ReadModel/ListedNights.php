<?php

declare(strict_types=1);

namespace App\Application\ListNights\ReadModel;

use App\Application\ListNights\Data\NightsQuery;
use RuntimeException;

/** The nights as a list reads them. It can be down: that throws. */
interface ListedNights
{
    /** @throws RuntimeException the store is down */
    public function nightPage(NightsQuery $query): NightPage;
}
