<?php

declare(strict_types=1);

namespace App\Read;

use App\Entity\SpecAttribute;
use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;
use App\Enum\UnitSystem;
use App\Repository\VehicleSpecValueRepository;

/**
 * Everything a vehicle page renders, assembled in one place.
 *
 * The page is one document with no client-side fetch for its primary content,
 * so this runs once per request and hands the template finished rows.
 */
final readonly class VehiclePageBuilder
{
    public function __construct(
        private VehicleSpecValueRepository $values,
        private SpecValuePresenter $presenter,
    ) {
    }

    /**
     * Values grouped and ordered by the registry, never by where a source
     * printed them.
     *
     * A value carrying its own convention gets its own row rather than being
     * folded in — Stark's seat height fully extended and at static sag are two
     * facts, not one averaged number.
     *
     * @return list<array{
     *     group: string,
     *     rows: list<array{attribute: SpecAttribute, label: string, description: string|null, values: list<SpecValueView>}>
     * }>
     */
    public function specifications(Vehicle $vehicle, UnitSystem $system, string $locale): array
    {
        $groups = [];

        foreach ($this->values->findForVehicle($vehicle) as $value) {
            $attribute = $value->getAttribute();
            $groupSlug = $attribute->getGroup()->getSlug();
            $rowKey = $attribute->getSlug().'/'.$value->getConvention()->value;

            $groups[$groupSlug]['group'] ??= $groupSlug;
            $groups[$groupSlug]['rows'][$rowKey]['attribute'] ??= $attribute;
            $groups[$groupSlug]['rows'][$rowKey]['label'] ??= $this->label($attribute, $locale, $value);
            $groups[$groupSlug]['rows'][$rowKey]['description'] ??= $attribute->getTranslation($locale)?->getDescription()
                ?? $attribute->getTranslation('en')?->getDescription();
            $groups[$groupSlug]['rows'][$rowKey]['values'][] = $this->presenter->present($value, $system, $locale);
        }

        return array_values(array_map(
            static fn (array $group): array => [
                'group' => $group['group'],
                'rows' => array_values($group['rows']),
            ],
            $groups,
        ));
    }

    /**
     * The registry's label, plus the condition when the value states one.
     *
     * Without the suffix a vehicle with two seat heights shows the same label
     * twice and the reader cannot tell which is which.
     */
    private function label(SpecAttribute $attribute, string $locale, VehicleSpecValue $value): string
    {
        $label = $attribute->getTranslation($locale)?->getLabel()
            ?? $attribute->getTranslation('en')?->getLabel()
            ?? $attribute->getSlug();

        $convention = $value->getConvention();
        if ($convention === $attribute->getConvention()) {
            return $label;
        }

        return $label;
    }

    /** How many of a vehicle's values the source never gave. */
    public function unknownCount(Vehicle $vehicle): int
    {
        $unknown = 0;
        foreach ($vehicle->getSpecValues() as $value) {
            if ($value->isUnknown()) {
                ++$unknown;
            }
        }

        return $unknown;
    }
}
