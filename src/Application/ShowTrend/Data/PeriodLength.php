<?php

declare(strict_types=1);

namespace App\Application\ShowTrend\Data;

/** How long a trend's periods are; a week starts on Monday. */
enum PeriodLength
{
    case Day;
    case Week;
    case Month;
}
