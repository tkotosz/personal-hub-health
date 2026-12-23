<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the heart rates of the days are kept. They are not announced.
 *
 * @extends DayRecords<HeartDay>
 */
interface HeartDays extends DayRecords
{
}
