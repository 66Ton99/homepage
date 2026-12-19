<?php

declare(strict_types=1);

namespace App\Read;

use App\Entity\VehicleSpecValue;
use App\Enum\DataType;
use App\Enum\MeasurementConvention;
use App\Enum\UnitSystem;
use App\Spec\ConventionConverter;
use App\Spec\UnitConverter;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns a stored value into what the page shows.
 *
 * Three rules, all of them requirements rather than styling:
 *
 * - **Unknown renders as an em dash.** Never as the source's placeholder, and
 *   never as zero.
 * - **A converted figure is marked as converted.** Every display number is
 *   recomputed from the canonical value, so switching a page to imperial
 *   cannot drift; but a reader checking a figure against the manufacturer
 *   needs to know whether they are looking at a quote or at arithmetic.
 * - **A value measured under a different convention is moved onto the
 *   attribute's, or left alone and annotated.** Rake and steering head angle
 *   have a declared conversion; torque at the motor shaft and torque at the
 *   rear wheel do not, and inventing one would be a wrong answer rather than a
 *   rounding error.
 */
final readonly class SpecValuePresenter
{
    public function __construct(
        private UnitConverter $units,
        private ConventionConverter $conventions,
        private TranslatorInterface $translator,
    ) {
    }

    public function present(VehicleSpecValue $value, UnitSystem $system, string $locale): SpecValueView
    {
        $attribute = $value->getAttribute();
        $convention = $value->getConvention();
        $reconciled = false;

        if ($value->isUnknown()) {
            return new SpecValueView(
                display: '—',
                unit: null,
                converted: false,
                unknown: true,
                convention: $convention,
                reconciled: false,
                original: $value->getValueOriginal(),
                note: $value->getNote(),
                source: $value->getSource(),
                variant: $value->getVariant()?->getName(),
                introducedInRevision: $value->getIntroducedInRevision()?->getId(),
            );
        }

        $type = $attribute->getDataType();
        $unitLabel = $this->unitLabel($value, $system, $locale);
        $converted = false;
        $canonical = null;

        if (DataType::Decimal === $type || DataType::Integer === $type) {
            // The only shape that yields a figure other rows can be compared
            // against, so the only one that fills $canonical in.
            [$display, $canonical] = $this->number($value, $system, $locale, $converted, $convention, $reconciled);
        } else {
            $display = match ($type) {
                DataType::Boolean => $this->translator->trans($value->getValueBool() ? 'value.yes' : 'value.no', locale: $locale),
                DataType::Ratio => \sprintf('%d:%d', (int) $value->getRatioNumerator(), (int) $value->getRatioDenominator()),
                DataType::Range => $this->range($value, $system, $locale, $converted),
                default => (string) $value->getValueText(),
            };
        }

        return new SpecValueView(
            display: $display,
            unit: $unitLabel,
            converted: $converted,
            unknown: false,
            convention: $reconciled ? $attribute->getConvention() : $convention,
            reconciled: $reconciled,
            original: trim($value->getValueOriginal()),
            note: $value->getNote(),
            source: $value->getSource(),
            variant: $value->getVariant()?->getName(),
            introducedInRevision: $value->getIntroducedInRevision()?->getId(),
            canonical: $canonical,
        );
    }

    /**
     * The figure as the page shows it, and the same figure in the attribute's
     * canonical unit and convention — what a comparison row sorts on.
     *
     * @return array{string, float}
     */
    private function number(
        VehicleSpecValue $value,
        UnitSystem $system,
        string $locale,
        bool &$converted,
        MeasurementConvention $convention,
        bool &$reconciled,
    ): array {
        $attribute = $value->getAttribute();

        $canonical = (float) $value->getValueCanonical();

        $normalised = $this->conventions->normalise($canonical, $convention, $attribute->getConvention());
        $canonical = $normalised['value'];
        $reconciled = $normalised['converted'];

        $unit = $this->displayUnit($attribute->getCanonicalUnit(), $system, $attribute->getMetricUnit(), $attribute->getImperialUnit());
        $shown = '' === $unit ? $canonical : $this->units->fromCanonical($canonical, $unit);

        // Quoted when the page shows the figure in the unit the source used
        // and nothing was reconciled; computed otherwise.
        $converted = $reconciled || ($unit !== ($value->getUnitOriginal() ?? $unit));

        return [$this->format($shown, $locale), $canonical];
    }

    private function range(VehicleSpecValue $value, UnitSystem $system, string $locale, bool &$converted): string
    {
        $attribute = $value->getAttribute();

        $unit = $this->displayUnit($attribute->getCanonicalUnit(), $system, $attribute->getMetricUnit(), $attribute->getImperialUnit());
        $min = (float) $value->getValueMin();
        $max = (float) $value->getValueMax();

        if ('' !== $unit) {
            $min = $this->units->fromCanonical($min, $unit);
            $max = $this->units->fromCanonical($max, $unit);
        }

        $converted = $unit !== ($value->getUnitOriginal() ?? $unit);

        return $this->format($min, $locale).'–'.$this->format($max, $locale);
    }

    private function displayUnit(string $canonical, UnitSystem $system, ?string $metric, ?string $imperial): string
    {
        if ('' === $canonical) {
            return '';
        }

        return $this->units->displayUnit($canonical, $system, $metric, $imperial);
    }

    /**
     * The unit as this locale writes it — `kW` in English, `кВт` in Ukrainian.
     *
     * The registry's translated label is used for the metric spelling; an
     * imperial unit has no translated label because the imperial system has no
     * Ukrainian spelling anyone uses.
     */
    private function unitLabel(VehicleSpecValue $value, UnitSystem $system, string $locale): ?string
    {
        $attribute = $value->getAttribute();
        if (!$attribute->getDataType()->hasUnit()) {
            return null;
        }

        $canonical = $attribute->getCanonicalUnit();
        if ('' === $canonical) {
            return null;
        }

        $unit = $this->displayUnit($canonical, $system, $attribute->getMetricUnit(), $attribute->getImperialUnit());
        $translated = $attribute->getTranslation($locale)?->getUnitLabel();

        if (UnitSystem::Metric === $system && null !== $translated) {
            return $translated;
        }

        return $unit;
    }

    /**
     * Locale-aware, and never more digits than the quantity deserves.
     *
     * A canonical value carries twelve significant digits so that snapshots
     * compare cleanly; showing them would be a lie about how precisely anybody
     * measured a seat height.
     */
    private function format(float $number, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, abs($number) >= 100 ? 1 : 2);
        $formatter->setAttribute(\NumberFormatter::GROUPING_USED, 1);

        return $formatter->format($number) ?: (string) $number;
    }
}
