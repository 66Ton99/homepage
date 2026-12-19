<?php

declare(strict_types=1);

namespace App\Enum;

/** Closed vocabulary — the index filters on it, so it cannot be free text. */
enum VehicleCategory: string
{
    case Enduro = 'enduro';
    case Motocross = 'motocross';
    case Trail = 'trail';
    case Supermoto = 'supermoto';
    case Trials = 'trials';
    case Street = 'street';
    case Adventure = 'adventure';
    case Scooter = 'scooter';

    public function labelKey(): string
    {
        return 'category.'.$this->value;
    }
}
