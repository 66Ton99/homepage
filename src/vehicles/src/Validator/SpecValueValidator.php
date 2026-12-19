<?php

declare(strict_types=1);

namespace App\Validator;

use App\Enum\DataType;
use App\Form\Model\SpecValueInput;
use App\Spec\Exception\ValueParseException;
use App\Spec\UnitConverter;
use App\Spec\ValueParser;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * The server's half. It parses with the same {@see ValueParser} the importer
 * uses, so a value a fixture would refuse is a value the form refuses.
 */
final class SpecValueValidator extends ConstraintValidator
{
    public function __construct(
        private readonly ValueParser $parser,
        private readonly UnitConverter $converter,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SpecValue) {
            throw new UnexpectedTypeException($constraint, SpecValue::class);
        }

        if (!$value instanceof SpecValueInput) {
            throw new UnexpectedTypeException($value, SpecValueInput::class);
        }

        $row = $value;

        if (null === $row->attribute) {
            // Nothing to check against yet; the attribute's own NotNull says so.
            return;
        }

        // An unknown value holds no number by definition, so there is nothing
        // here to read. The note is where the source's wording goes.
        if ($row->unknown) {
            return;
        }

        $raw = null === $row->raw ? '' : trim($row->raw);
        if ('' === $raw) {
            $this->violate($constraint, $constraint->requiredMessage, $raw);

            return;
        }

        $attribute = $row->attribute;

        try {
            $parsed = $this->parser->parse($raw, $attribute->getDataType());
        } catch (ValueParseException) {
            $this->violate($constraint, $constraint->invalidMessage, $raw);

            return;
        }

        $canonicalUnit = $attribute->getCanonicalUnit();
        if ('' === $canonicalUnit || DataType::Ratio === $attribute->getDataType()) {
            $this->checkBounds($parsed->number, $attribute->getMinCanonical(), $attribute->getMaxCanonical(), $constraint, $raw);

            return;
        }

        $sourceUnit = $parsed->unit ?? $canonicalUnit;

        try {
            foreach ([$parsed->number, $parsed->min, $parsed->max] as $number) {
                if (null === $number) {
                    continue;
                }

                $this->checkBounds(
                    $this->converter->convert($number, $sourceUnit, $canonicalUnit),
                    $attribute->getMinCanonical(),
                    $attribute->getMaxCanonical(),
                    $constraint,
                    $raw,
                );
            }
        } catch (\InvalidArgumentException) {
            $this->violate($constraint, $constraint->unknownUnitMessage, $sourceUnit);
        }
    }

    /**
     * Reported against the value field rather than the row, so the error lands
     * under the input that caused it.
     */
    private function violate(SpecValue $constraint, string $message, string $value): void
    {
        $this->context->buildViolation($message)
            ->atPath($constraint->valueField)
            ->setParameter('{{ value }}', $value)
            ->addViolation();
    }

    private function checkBounds(?float $number, ?float $min, ?float $max, SpecValue $constraint, string $raw): void
    {
        if (null === $number) {
            return;
        }

        if ((null !== $min && $number < $min) || (null !== $max && $number > $max)) {
            $this->violate($constraint, $constraint->rangeMessage, $raw);
        }
    }
}
