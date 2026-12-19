<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * A specification value, checked against the rule for whichever attribute its
 * row selects.
 *
 * Carries the whole registry rather than one attribute's rule, because a row
 * added after page load has no attribute yet: the browser reads the sibling
 * select at validation time and looks the rule up here. That is also what
 * makes the prototype row — the one every new row is cloned from — carry a
 * usable constraint at all.
 *
 * Standalone rather than an extension of `Range`. The bundle picks the option
 * a pluralised message counts by from a table of Symfony's own constraints,
 * and a constraint that extends one inherits its options and its validator,
 * which does not call setPlural(). Extending Range would lose plural selection
 * on every message that table does not name.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class SpecValue extends Constraint
{
    /**
     * @param array<string, array{
     *     dataType: string,
     *     canonicalUnit: string,
     *     units: array<string, float>,
     *     min: float|null,
     *     max: float|null,
     *     label: string
     * }> $attributes keyed by attribute slug
     * @param string $attributeField the sibling field naming the attribute
     * @param string $valueField      the field the violation is reported on
     */
    public function __construct(
        public array $attributes = [],
        public string $attributeField = 'attribute',
        public string $valueField = 'raw',
        public string $invalidMessage = 'edit.value_unreadable',
        public string $unknownUnitMessage = 'edit.value_unknown_unit',
        public string $rangeMessage = 'edit.value_out_of_range',
        public string $requiredMessage = 'edit.value_required',
        mixed $options = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct($options ?? [], $groups, $payload);
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
