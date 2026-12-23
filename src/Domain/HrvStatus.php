<?php

declare(strict_types=1);

namespace App\Domain;

/** How Garmin sees the last week's heart rate variability against the owner's usual range. */
enum HrvStatus: string
{
    case Balanced = 'BALANCED';
    case Unbalanced = 'UNBALANCED';
    case Low = 'LOW';
    case Poor = 'POOR';
}
