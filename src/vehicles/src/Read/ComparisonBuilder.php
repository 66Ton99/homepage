<?php

declare(strict_types=1);

namespace App\Read;

use App\Entity\SpecAttribute;
use App\Entity\Vehicle;
use App\Enum\MeasurementConvention;
use App\Enum\UnitSystem;
use App\Repository\VehicleSpecValueRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Two or more vehicles, attribute by attribute.
 *
 * The whole difficulty of this view is that "the same attribute" is not the
 * same measurement. Three rules follow, and none of them is presentation:
 *
 * - **A row holds one convention.** Values measured differently never share a
 *   row unless a conversion between them is declared. KTM's steering head
 *   angle from horizontal and Stark's rake from vertical do share one, because
 *   the two are complementary and the conversion is exact — so both are moved
 *   onto the attribute's convention and the raw 65.6 is never set against 26.1.
 *   Torque at the motor shaft and torque at the rear wheel do not, so they
 *   become two rows and the attribute carries a note naming both measuring
 *   points.
 * - **The unit is stated once**, in the row header, because a column of
 *   figures in one unit is the entire point of converting on write.
 * - **Unknown is excluded from the row's extremes**, never counted as zero. A
 *   wheelbase nobody published must not win "shortest".
 *
 * @phpstan-type PartialRow array{
 *     attribute: SpecAttribute,
 *     convention: MeasurementConvention,
 *     unit: string|null,
 *     cells: list<list<SpecValueView>>
 * }
 */
final readonly class ComparisonBuilder
{
    public function __construct(
        private VehicleSpecValueRepository $values,
        private SpecValuePresenter $presenter,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<Vehicle> $vehicles in the order the reader asked for them
     *
     * @return list<array{
     *     group: string,
     *     rows: list<array{
     *         attribute: SpecAttribute,
     *         label: string,
     *         unit: string|null,
     *         convention: MeasurementConvention,
     *         conventionNote: string|null,
     *         cells: list<list<SpecValueView>>,
     *         min: float|null,
     *         max: float|null,
     *         differs: bool
     *     }>
     * }>
     */
    public function build(array $vehicles, UnitSystem $system, string $locale): array
    {
        $count = \count($vehicles);

        /** @var array<string, array<string, PartialRow>> $groups */
        $groups = [];

        foreach ($vehicles as $column => $vehicle) {
            foreach ($this->values->findForVehicle($vehicle) as $value) {
                $attribute = $value->getAttribute();

                // The registry decides what is worth comparing. A frame
                // description is a fact about one bike, not a column.
                if (!$attribute->isComparable()) {
                    continue;
                }

                $view = $this->presenter->present($value, $system, $locale);

                // Keyed by the convention the value ended up in — after
                // reconciliation, so rake from either baseline lands together.
                $groupSlug = $attribute->getGroup()->getSlug();
                $rowKey = $attribute->getSlug().'/'.$view->convention->value;

                $groups[$groupSlug][$rowKey] ??= [
                    'attribute' => $attribute,
                    'convention' => $view->convention,
                    'unit' => null,
                    'cells' => array_fill(0, $count, []),
                ];

                // An unknown value carries no unit label, so a row whose first
                // value happened to be unknown takes the unit from the next
                // one that has it.
                $groups[$groupSlug][$rowKey]['unit'] ??= $view->unit;
                $groups[$groupSlug][$rowKey]['cells'][$column][] = $view;
            }
        }

        $built = [];
        foreach ($groups as $groupSlug => $rows) {
            $conventionsPerAttribute = self::conventionsPerAttribute($rows);

            $built[] = [
                'group' => $groupSlug,
                'rows' => array_values(array_map(
                    fn (array $row): array => $this->finish($row, $locale, $conventionsPerAttribute),
                    $rows,
                )),
            ];
        }

        return $built;
    }

    /**
     * Which conventions each attribute turned up in.
     *
     * More than one means the attribute could not be reconciled into a single
     * row, which is a fact about the sources that the reader has to be told
     * rather than a formatting detail.
     *
     * @param array<string, array<string, mixed>> $rows
     *
     * @return array<string, list<MeasurementConvention>>
     */
    private static function conventionsPerAttribute(array $rows): array
    {
        $seen = [];
        foreach ($rows as $row) {
            /** @var SpecAttribute $attribute */
            $attribute = $row['attribute'];
            /** @var MeasurementConvention $convention */
            $convention = $row['convention'];
            $seen[$attribute->getSlug()][$convention->value] = $convention;
        }

        return array_map(array_values(...), $seen);
    }

    /**
     * @param PartialRow                                 $row
     * @param array<string, list<MeasurementConvention>> $conventionsPerAttribute
     *
     * @return array{
     *     attribute: SpecAttribute, label: string, unit: string|null,
     *     convention: MeasurementConvention, conventionNote: string|null,
     *     cells: list<list<SpecValueView>>, min: float|null, max: float|null, differs: bool
     * }
     */
    private function finish(array $row, string $locale, array $conventionsPerAttribute): array
    {
        $attribute = $row['attribute'];
        $convention = $row['convention'];
        $cells = $row['cells'];

        [$min, $max] = self::extremes($cells);

        $conventions = $conventionsPerAttribute[$attribute->getSlug()] ?? [$convention];

        return [
            'attribute' => $attribute,
            'label' => $this->label($attribute, $convention, $locale, \count($conventions) > 1),
            'unit' => $row['unit'],
            'convention' => $convention,
            'conventionNote' => \count($conventions) > 1
                ? $this->conventionNote($conventions, $locale)
                : null,
            'cells' => $cells,
            'min' => $min,
            'max' => $max,
            // Two cells holding numbers that are not the same number. Purely a
            // reading aid: the view marks the ends of the row and draws no
            // conclusion about which end is better.
            'differs' => null !== $min && null !== $max && $min !== $max,
        ];
    }

    /**
     * The row's ends, over values that have one.
     *
     * An unknown carries no number at all, so it never reaches this — which is
     * the requirement, expressed as the absence of a special case rather than
     * as one.
     *
     * @param list<list<SpecValueView>> $cells
     *
     * @return array{float|null, float|null}
     */
    private static function extremes(array $cells): array
    {
        $numbers = [];
        foreach ($cells as $views) {
            foreach ($views as $view) {
                if (null !== $view->canonical) {
                    $numbers[] = $view->canonical;
                }
            }
        }

        if (\count($numbers) < 2) {
            return [null, null];
        }

        return [min($numbers), max($numbers)];
    }

    /**
     * The registry's label, with the measuring point appended when the same
     * attribute appears more than once in this comparison.
     */
    private function label(SpecAttribute $attribute, MeasurementConvention $convention, string $locale, bool $qualify): string
    {
        $label = $attribute->getTranslation($locale)?->getLabel()
            ?? $attribute->getTranslation('en')?->getLabel()
            ?? $attribute->getSlug();

        if (!$qualify || MeasurementConvention::None === $convention) {
            return $label;
        }

        return \sprintf('%s (%s)', $label, $this->translator->trans($convention->labelKey(), locale: $locale));
    }

    /**
     * @param list<MeasurementConvention> $conventions
     */
    private function conventionNote(array $conventions, string $locale): string
    {
        $names = array_map(
            fn (MeasurementConvention $c): string => $this->translator->trans($c->labelKey(), locale: $locale),
            $conventions,
        );

        return $this->translator->trans(
            'compare.conventions_differ',
            ['%points%' => implode(', ', array_filter($names))],
            locale: $locale,
        );
    }
}
