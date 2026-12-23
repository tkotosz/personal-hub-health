<?php

declare(strict_types=1);

namespace App\Application\ListWeighIns\Component;

use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\ListedWeighIns;
use App\Application\ListWeighIns\ReadModel\WeighInPage;

/** The page asked for. */
final readonly class FindPage
{
    public function __construct(private ListedWeighIns $weighIns)
    {
    }

    public function __invoke(WeighInsQuery $query): WeighInPage
    {
        return $this->weighIns->page($query);
    }
}
