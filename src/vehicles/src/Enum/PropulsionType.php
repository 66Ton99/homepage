<?php

declare(strict_types=1);

namespace App\Enum;

enum PropulsionType: string
{
    case Electric = 'electric';
    case Combustion = 'combustion';
    case Hybrid = 'hybrid';

    public function labelKey(): string
    {
        return 'propulsion.'.$this->value;
    }
}
