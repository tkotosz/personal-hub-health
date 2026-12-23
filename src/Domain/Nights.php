<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where the nights are kept. A new one is announced as `health.night.recorded`.
 *
 * @extends DayRecords<Night>
 */
interface Nights extends DayRecords
{
}
