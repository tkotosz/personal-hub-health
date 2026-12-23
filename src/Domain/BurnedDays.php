<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the calories burned on the days are kept. They are not announced.
 *
 * @extends DayRecords<BurnedDay>
 */
interface BurnedDays extends DayRecords
{
}
