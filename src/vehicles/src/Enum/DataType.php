<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What a specification value is, fixed once by the attribute registry.
 *
 * `Range` carries the KTM sheet's `90 - 265 V`; `Ratio` carries its `13:50`.
 * Both would be text in a naive model, which is how you end up unable to sort
 * by final drive or filter by charger voltage.
 */
enum DataType: string
{
    case Decimal = 'decimal';
    case Integer = 'integer';
    case Text = 'string';
    case Boolean = 'boolean';
    case Enumeration = 'enum';
    case Range = 'range';
    case Ratio = 'ratio';

    /** Types whose values live in value_canonical / value_min / value_max. */
    public function isNumeric(): bool
    {
        return match ($this) {
            self::Decimal, self::Integer, self::Range, self::Ratio => true,
            default => false,
        };
    }

    /** Types that carry a unit. A ratio is dimensionless; text has no unit. */
    public function hasUnit(): bool
    {
        return match ($this) {
            self::Decimal, self::Integer, self::Range => true,
            default => false,
        };
    }
}
