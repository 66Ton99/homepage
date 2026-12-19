<?php

declare(strict_types=1);

namespace App\Spec\Exception;

final class UnknownUnitException extends \InvalidArgumentException
{
    public function __construct(public readonly string $spelling)
    {
        parent::__construct(\sprintf('No unit is registered under "%s".', $spelling));
    }
}
