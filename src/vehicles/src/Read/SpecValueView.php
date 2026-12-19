<?php

declare(strict_types=1);

namespace App\Read;

use App\Entity\Source;
use App\Enum\MeasurementConvention;

/** One specification value, ready to render. */
final readonly class SpecValueView
{
    /**
     * @param string                    $display     the number or text as the page shows it
     * @param string|null               $unit        translated unit label, or null where the value carries none
     * @param bool                      $converted   true when this page computed the figure rather than quoting it
     * @param bool                      $unknown     true when the source did not give a value
     * @param MeasurementConvention     $convention  how the figure was measured
     * @param bool                      $reconciled  true when the figure was moved onto the attribute's convention
     * @param string                    $original    what the source printed, verbatim
     * @param string|null               $variant     the variant this value belongs to, if any
     * @param float|null                $canonical   the figure in the attribute's canonical unit *and*
     *                                               convention, or null where there is nothing to
     *                                               compare — an unknown, a text value, a range
     */
    public function __construct(
        public string $display,
        public ?string $unit,
        public bool $converted,
        public bool $unknown,
        public MeasurementConvention $convention,
        public bool $reconciled,
        public string $original,
        public ?string $note,
        public ?Source $source,
        public ?string $variant,
        public ?int $introducedInRevision,
        public ?float $canonical = null,
    ) {
    }
}
