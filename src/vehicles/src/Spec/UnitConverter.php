<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\UnitSystem;
use App\Spec\Exception\UnitMismatchException;

/**
 * Converts between any two units of the same dimension, through the canonical
 * one.
 *
 * Conversion happens on write, never on read: a value is stored canonical
 * *and* verbatim, so a comparison has one number to work with and a citation
 * has the source's own wording. Display conversions run from the canonical
 * value, which is why switching a page to imperial cannot drift — every unit
 * system is one hop from canonical rather than a chain of hops from whatever
 * the source happened to use.
 */
final readonly class UnitConverter
{
    public function __construct(private UnitRegistry $units)
    {
    }

    /** Source value in the source's own unit, expressed in the canonical one. */
    public function toCanonical(float $value, string $unit): float
    {
        return $value * $this->units->get($unit)->factor;
    }

    /** Canonical value expressed in some other unit of the same dimension. */
    public function fromCanonical(float $canonical, string $unit): float
    {
        return $canonical / $this->units->get($unit)->factor;
    }

    /** @throws UnitMismatchException when the two units measure different things */
    public function convert(float $value, string $from, string $to): float
    {
        $source = $this->units->get($from);
        $target = $this->units->get($to);

        if ($source->dimension !== $target->dimension) {
            throw new UnitMismatchException($source, $target);
        }

        if ($source->symbol === $target->symbol) {
            return $value;
        }

        return $value * $source->factor / $target->factor;
    }

    /**
     * The unit a value should be *shown* in.
     *
     * An attribute names its own display units — seat height is read in
     * millimetres and inches, not in metres and feet — and falls back to the
     * canonical unit when it names none.
     */
    public function displayUnit(
        string $canonicalUnit,
        UnitSystem $system,
        ?string $metricUnit = null,
        ?string $imperialUnit = null,
    ): string {
        $preferred = match ($system) {
            UnitSystem::Metric => $metricUnit,
            UnitSystem::Imperial => $imperialUnit,
        };

        if (null !== $preferred && $this->units->has($preferred)) {
            return $this->units->get($preferred)->symbol;
        }

        return $this->units->get($canonicalUnit)->symbol;
    }

    public function registry(): UnitRegistry
    {
        return $this->units;
    }
}
