<?php

declare(strict_types=1);

namespace App\Application\ListWeighIns;

use App\Application\ListWeighIns\Component\FindPage;
use App\Application\ListWeighIns\Data\WeighInsQuery;
use App\Application\ListWeighIns\ReadModel\WeighInPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of weigh-ins. */
final readonly class ListWeighIns
{
    /** @return Pipeline<WeighInsQuery, WeighInPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WeighInsQuery::class, 'List weigh-ins')
            ->pipe(FindPage::class);
    }
}
