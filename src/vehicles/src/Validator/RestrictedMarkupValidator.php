<?php

declare(strict_types=1);

namespace App\Validator;

use App\Wiki\MarkupSanitiser;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class RestrictedMarkupValidator extends ConstraintValidator
{
    public function __construct(private readonly MarkupSanitiser $markup)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RestrictedMarkup) {
            throw new UnexpectedTypeException($constraint, RestrictedMarkup::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }

        // Each problem names itself, so an editor is told which rule they hit
        // rather than "invalid".
        foreach ($this->markup->problems($value) as $problem) {
            $this->context->buildViolation($problem)->addViolation();
        }
    }
}
