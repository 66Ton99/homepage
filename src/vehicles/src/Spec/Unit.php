<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\Dimension;
use App\Enum\UnitSystem;

/**
 * One unit: what it measures, how it relates to its dimension's canonical
 * unit, and which display system it belongs to.
 *
 * `factor` converts *to* canonical: canonical = value * factor.
 */
final readonly class Unit
{
    /**
     * @param list<string> $aliases spellings a source might use, matched case-insensitively
     */
    public function __construct(
        public string $symbol,
        public Dimension $dimension,
        public float $factor,
        public ?UnitSystem $system = null,
        public array $aliases = [],
    ) {
    }

    public function isCanonical(): bool
    {
        return $this->symbol === $this->dimension->canonicalUnit();
    }
}
