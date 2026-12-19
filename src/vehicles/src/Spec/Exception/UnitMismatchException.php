<?php

declare(strict_types=1);

namespace App\Spec\Exception;

use App\Spec\Unit;

/**
 * Thrown when a conversion crosses dimensions — a length asked for in
 * kilograms. Always a data or registry error, never a rounding one.
 */
final class UnitMismatchException extends \InvalidArgumentException
{
    public function __construct(public readonly Unit $from, public readonly Unit $to)
    {
        parent::__construct(\sprintf(
            '"%s" measures %s and "%s" measures %s; there is no conversion between them.',
            $from->symbol,
            $from->dimension->value,
            $to->symbol,
            $to->dimension->value,
        ));
    }
}
