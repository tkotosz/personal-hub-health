<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ShowTrend\Data\PeriodLength;

/** A trend's periods in PostgreSQL's words. */
final readonly class PeriodUnit
{
    /** @return string the first day of the period a row's `day` is in, as text */
    public static function firstDay(PeriodLength $by): string
    {
        $unit = match ($by) {
            PeriodLength::Day => 'day',
            PeriodLength::Week => 'week',
            PeriodLength::Month => 'month',
        };

        return "to_char(date_trunc('$unit', day), 'YYYY-MM-DD')";
    }
}
