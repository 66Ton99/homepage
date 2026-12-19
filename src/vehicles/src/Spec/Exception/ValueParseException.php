<?php

declare(strict_types=1);

namespace App\Spec\Exception;

use App\Enum\DataType;

/**
 * A source string that does not fit the attribute's declared data type.
 *
 * Always fatal to an import: a partially written vehicle is worse than none,
 * and the whole point of the registry is that the type was decided before the
 * value arrived.
 */
final class ValueParseException extends \RuntimeException
{
    public function __construct(
        public readonly string $raw,
        public readonly DataType $expected,
        string $why,
        public readonly ?string $row = null,
    ) {
        parent::__construct(\sprintf(
            '%s: cannot read "%s" as %s — %s',
            $row ?? 'value',
            $raw,
            $expected->value,
            $why,
        ));
    }
}
