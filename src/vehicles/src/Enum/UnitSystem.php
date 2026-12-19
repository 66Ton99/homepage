<?php

declare(strict_types=1);

namespace App\Enum;

enum UnitSystem: string
{
    case Metric = 'metric';
    case Imperial = 'imperial';
}
