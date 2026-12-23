<?php

declare(strict_types=1);

namespace App\Application\ListNights\Component;

use App\Application\ListNights\Data\NightsQuery;
use App\Application\ListNights\ReadModel\ListedNights;
use App\Application\ListNights\ReadModel\NightPage;

/** The page asked for, found by the store. */
final readonly class FindNights
{
    public function __construct(private ListedNights $store)
    {
    }

    public function __invoke(NightsQuery $query): NightPage
    {
        return $this->store->nightPage($query);
    }
}
