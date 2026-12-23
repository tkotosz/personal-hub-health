<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the heart rate variability of the nights is kept. It is not announced.
 *
 * @extends DayRecords<HrvNight>
 */
interface HrvNights extends DayRecords
{
}
