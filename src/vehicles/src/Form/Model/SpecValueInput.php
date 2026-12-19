<?php

declare(strict_types=1);

namespace App\Form\Model;

use App\Entity\SpecAttribute;
use App\Entity\Source;
use App\Entity\VehicleVariant;
use App\Enum\MeasurementConvention;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One row of the specification editor.
 *
 * An editor types what the source printed — `910 MM`, `50,4 V`, `13:50` — and
 * the same {@see \App\Spec\ValueParser} the importer uses turns it into a
 * typed value. One code path for a fixture and for a form is the only way the
 * two stay honest about the same input.
 */
final class SpecValueInput
{
    #[Assert\NotNull(message: 'edit.attribute_required')]
    public ?SpecAttribute $attribute = null;

    public ?VehicleVariant $variant = null;

    public MeasurementConvention $convention = MeasurementConvention::None;

    /**
     * Verbatim, as the source printed it. The `SpecValue` constraint is added
     * by the form type rather than declared here, because it carries the whole
     * attribute registry as options — which is what lets a row added after
     * page load be checked against the rule for whichever attribute it picks.
     */
    #[Assert\Length(max: 255)]
    public ?string $raw = null;

    /** The source published no value. Distinct from an empty field. */
    public bool $unknown = false;

    #[Assert\Length(max: 2000)]
    public ?string $note = null;

    #[Assert\NotNull(message: 'edit.source_required')]
    public ?Source $source = null;

    public function isEmpty(): bool
    {
        return null === $this->attribute && !$this->unknown && (null === $this->raw || '' === trim($this->raw));
    }
}
