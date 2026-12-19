<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DataType;
use App\Enum\MeasurementConvention;
use App\Repository\VehicleSpecValueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One specification value.
 *
 * Two things about this table are the whole data model in miniature.
 *
 * **Canonical and original both.** `valueCanonical` is in the attribute's
 * canonical unit; `valueOriginal` and `unitOriginal` are exactly what the
 * source printed, decimal comma and shouted unit included. KTM says `112 KG`
 * and Stark says `264 lbs` — a comparison needs one of those converted and a
 * citation needs the other untouched. Conversion happens on write, never on
 * read.
 *
 * **Unknown is a state.** `isUnknown` is a column, not a magic value. An
 * unknown value holds no number, renders as an em dash, is excluded from
 * minima, maxima and averages rather than counted as zero, and is what the
 * "needs data" queue is built from. KTM's printed `FEHLENDE VARIABLE` lands
 * here with the placeholder kept only in `note`.
 */
#[ORM\Entity(repositoryClass: VehicleSpecValueRepository::class)]
#[ORM\Table(name: 'vehicle_spec_value')]
#[ORM\UniqueConstraint(
    name: 'uniq_value_vehicle_variant_attribute_convention',
    columns: ['vehicle_id', 'variant_key', 'attribute_id', 'convention'],
)]
#[ORM\Index(name: 'idx_value_attribute', columns: ['attribute_id'])]
#[ORM\Index(name: 'idx_value_unknown', columns: ['is_unknown'])]
#[ORM\Index(name: 'idx_value_canonical', columns: ['attribute_id', 'value_canonical'])]
class VehicleSpecValue
{
    /**
     * Significant digits kept in a canonical value.
     *
     * Two reasons, and neither is fussiness about physics. A double survives a
     * database round-trip with fewer digits than PHP prints, so an unrounded
     * `264 lbs → 119.74838568000001 kg` comes back as `119.74838568` and every
     * snapshot comparison after that reports a change nobody made. And a
     * measurement read off a spec sheet has three or four honest digits;
     * twelve is already far past anything a manufacturer publishes.
     */
    private const int CANONICAL_PRECISION = 12;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class, inversedBy: 'specValues')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    /** Null when the value is shared by every variant of the model year. */
    #[ORM\ManyToOne(targetEntity: VehicleVariant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?VehicleVariant $variant = null;

    /**
     * The variant's slug, or `-` for a shared value.
     *
     * Redundant with `variant_id`, and there for one reason: MySQL treats
     * every NULL in a unique index as distinct, so a unique key over a
     * nullable `variant_id` would let two shared values of the same attribute
     * both be written. This column is never null, so the constraint below
     * actually constrains the shared case as well.
     */
    #[ORM\Column(length: 64, options: ['default' => '-'])]
    private string $variantKey = '-';

    #[ORM\ManyToOne(targetEntity: SpecAttribute::class)]
    #[ORM\JoinColumn(nullable: false)]
    private SpecAttribute $attribute;

    #[ORM\Column(nullable: true)]
    private ?float $valueCanonical = null;

    #[ORM\Column(nullable: true)]
    private ?float $valueMin = null;

    #[ORM\Column(nullable: true)]
    private ?float $valueMax = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $valueText = null;

    #[ORM\Column(nullable: true)]
    private ?bool $valueBool = null;

    /**
     * A ratio's two terms, kept whole. `13:50` reduced to 0.26 renders as 0.26,
     * and nobody writes a secondary gear ratio that way. The decimal lives in
     * `valueCanonical` so the column still sorts.
     */
    #[ORM\Column(nullable: true)]
    private ?int $ratioNumerator = null;

    #[ORM\Column(nullable: true)]
    private ?int $ratioDenominator = null;

    /** Verbatim, including the source's decimal separator and capitalisation. */
    #[ORM\Column(length: 255)]
    private string $valueOriginal = '';

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $unitOriginal = null;

    /**
     * Overrides the attribute's convention. Stark publishes seat height fully
     * extended *and* at static sag; both are the same attribute under
     * different conditions, and neither is an average of the other.
     *
     * Part of the unique key, so those two values coexist and a duplicate of
     * either still cannot.
     */
    #[ORM\Column(length: 32, enumType: MeasurementConvention::class, options: ['default' => 'none'])]
    private MeasurementConvention $convention = MeasurementConvention::None;

    #[ORM\Column]
    private bool $isUnknown = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\ManyToOne(targetEntity: Source::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Source $source = null;

    /** Which edit put this number on the page — shown in the value's detail. */
    #[ORM\ManyToOne(targetEntity: Revision::class)]
    #[ORM\JoinColumn(name: 'introduced_in_revision_id', nullable: true, onDelete: 'SET NULL')]
    private ?Revision $introducedInRevision = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getVariant(): ?VehicleVariant
    {
        return $this->variant;
    }

    public function setVariant(?VehicleVariant $variant): static
    {
        $this->variant = $variant;
        $this->variantKey = $variant?->getSlug() ?? '-';

        return $this;
    }

    public function getVariantKey(): string
    {
        return $this->variantKey;
    }

    public function getAttribute(): SpecAttribute
    {
        return $this->attribute;
    }

    public function setAttribute(SpecAttribute $attribute): static
    {
        $this->attribute = $attribute;

        return $this;
    }

    public function getValueCanonical(): ?float
    {
        return $this->valueCanonical;
    }

    public function setValueCanonical(?float $value): static
    {
        $this->valueCanonical = self::round($value);

        return $this;
    }

    /** Round to {@see CANONICAL_PRECISION} significant digits. */
    public static function round(?float $value): ?float
    {
        if (null === $value || 0.0 === $value || !is_finite($value)) {
            return $value;
        }

        $magnitude = (int) floor(log10(abs($value)));

        return round($value, self::CANONICAL_PRECISION - 1 - $magnitude);
    }

    public function getValueMin(): ?float
    {
        return $this->valueMin;
    }

    public function setValueMin(?float $min): static
    {
        $this->valueMin = self::round($min);

        return $this;
    }

    public function getValueMax(): ?float
    {
        return $this->valueMax;
    }

    public function setValueMax(?float $max): static
    {
        $this->valueMax = self::round($max);

        return $this;
    }

    public function getValueText(): ?string
    {
        return $this->valueText;
    }

    public function setValueText(?string $text): static
    {
        $this->valueText = $text;

        return $this;
    }

    public function getValueBool(): ?bool
    {
        return $this->valueBool;
    }

    public function setValueBool(?bool $value): static
    {
        $this->valueBool = $value;

        return $this;
    }

    public function getRatioNumerator(): ?int
    {
        return $this->ratioNumerator;
    }

    public function getRatioDenominator(): ?int
    {
        return $this->ratioDenominator;
    }

    public function setRatio(?int $numerator, ?int $denominator): static
    {
        $this->ratioNumerator = $numerator;
        $this->ratioDenominator = $denominator;

        return $this;
    }

    public function getValueOriginal(): string
    {
        return $this->valueOriginal;
    }

    public function setValueOriginal(string $original): static
    {
        $this->valueOriginal = $original;

        return $this;
    }

    public function getUnitOriginal(): ?string
    {
        return $this->unitOriginal;
    }

    public function setUnitOriginal(?string $unit): static
    {
        $this->unitOriginal = $unit;

        return $this;
    }

    /** The value's own convention, falling back to the attribute's. */
    public function getConvention(): MeasurementConvention
    {
        if (MeasurementConvention::None !== $this->convention) {
            return $this->convention;
        }

        return $this->attribute->getConvention();
    }

    public function getOwnConvention(): MeasurementConvention
    {
        return $this->convention;
    }

    public function setConvention(MeasurementConvention $convention): static
    {
        $this->convention = $convention;

        return $this;
    }

    public function isUnknown(): bool
    {
        return $this->isUnknown;
    }

    public function setUnknown(bool $unknown): static
    {
        $this->isUnknown = $unknown;
        if ($unknown) {
            $this->valueCanonical = null;
            $this->valueMin = null;
            $this->valueMax = null;
            $this->valueBool = null;
            $this->ratioNumerator = null;
            $this->ratioDenominator = null;
            $this->valueText = null;
        }

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getSource(): ?Source
    {
        return $this->source;
    }

    public function setSource(?Source $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getIntroducedInRevision(): ?Revision
    {
        return $this->introducedInRevision;
    }

    public function setIntroducedInRevision(?Revision $revision): static
    {
        $this->introducedInRevision = $revision;

        return $this;
    }

    public function getDataType(): DataType
    {
        return $this->attribute->getDataType();
    }

    /**
     * A key that identifies this value within a vehicle, for diffing two
     * snapshots and for the importer's idempotency check.
     */
    public function key(): string
    {
        return implode('/', [
            $this->attribute->getSlug(),
            $this->variantKey,
            $this->convention->value,
        ]);
    }
}
