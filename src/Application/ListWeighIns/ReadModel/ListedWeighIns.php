<?php

declare(strict_types=1);

namespace App\Application\ListWeighIns\ReadModel;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use RuntimeException;

/** The weigh-ins as a list reads them. It can be down: that throws. */
interface ListedWeighIns
{
    /** @throws RuntimeException the store is down */
    public function page(WeighInsQuery $query): WeighInPage;
}
