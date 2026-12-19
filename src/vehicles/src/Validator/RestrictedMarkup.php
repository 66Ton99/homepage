<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Prose the wiki can store.
 *
 * Standalone rather than an extension of a Symfony constraint, deliberately:
 * the validation bundle picks the option a pluralised message counts by from a
 * table of Symfony's own constraints, and falls back to naming convention for
 * everything else. A constraint that *extends* one of Symfony's inherits its
 * options and its validator — which does not call setPlural() — and loses
 * plural selection on any message the table does not name.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class RestrictedMarkup extends Constraint
{
    public string $message = 'markup.invalid';

    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
