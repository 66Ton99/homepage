<?php

declare(strict_types=1);

namespace App\Form;

use App\Repository\SpecAttributeRepository;
use App\Spec\UnitRegistry;

/**
 * The attribute registry, in the shape the browser needs it.
 *
 * One rule per attribute — data type, canonical unit, the units that convert
 * into it, and the bounds — generated from the same registry the server
 * validates against, so the two cannot disagree. Handed to the `SpecValue`
 * constraint as an option, which is how a row added after page load is checked
 * against whichever attribute it turns out to name.
 */
final readonly class RegistryOptions
{
    public function __construct(
        private SpecAttributeRepository $attributes,
        private UnitRegistry $units,
    ) {
    }

    /**
     * @return array<string, array{
     *     dataType: string,
     *     canonicalUnit: string,
     *     units: array<string, float>,
     *     min: float|null,
     *     max: float|null,
     *     label: string
     * }>
     */
    public function rules(string $locale): array
    {
        $rules = [];

        foreach ($this->attributes->findAllOrdered() as $attribute) {
            $canonical = $attribute->getCanonicalUnit();
            $units = [];

            if ('' !== $canonical) {
                $canonicalFactor = $this->units->get($canonical)->factor;

                // Every spelling of every unit of the same dimension, folded to
                // lower case: the browser sees `MM` and `mm` as the source
                // wrote them, and both have to resolve.
                foreach ($this->units->forDimension($this->units->get($canonical)->dimension) as $unit) {
                    foreach ([$unit->symbol, ...$unit->aliases] as $spelling) {
                        $units[UnitRegistry::normalise($spelling)] = $unit->factor / $canonicalFactor;
                    }
                }
            }

            $rules[$attribute->getSlug()] = [
                'dataType' => $attribute->getDataType()->value,
                'canonicalUnit' => $canonical,
                'units' => $units,
                'min' => $attribute->getMinCanonical(),
                'max' => $attribute->getMaxCanonical(),
                'label' => $attribute->getTranslation($locale)?->getLabel()
                    ?? $attribute->getTranslation('en')?->getLabel()
                    ?? $attribute->getSlug(),
            ];
        }

        return $rules;
    }
}
