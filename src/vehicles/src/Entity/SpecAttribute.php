<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DataType;
use App\Enum\MeasurementConvention;
use App\Repository\SpecAttributeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One entry in the attribute registry.
 *
 * The registry fixes data type, canonical unit, group, display order and
 * measurement convention *once*, so two bikes entered by two people five
 * months apart are still comparable. Free-text attribute names are not
 * accepted anywhere: the edit form offers registered attributes and a
 * "propose an attribute" path that is a moderator action.
 *
 * Source labels are not attribute names either. KTM prints
 * "Weight (without fuel)" on a battery-electric motorcycle; that maps to the
 * registry's dry-weight attribute, and the source's own wording survives in
 * the citation rather than in the schema.
 */
#[ORM\Entity(repositoryClass: SpecAttributeRepository::class)]
#[ORM\Table(name: 'spec_attribute')]
#[ORM\UniqueConstraint(name: 'uniq_spec_attribute_slug', columns: ['slug'])]
class SpecAttribute
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SpecGroup::class, inversedBy: 'attributes')]
    #[ORM\JoinColumn(nullable: false)]
    private SpecGroup $group;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', message: 'attribute.slug_format')]
    private string $slug = '';

    #[ORM\Column(length: 16, enumType: DataType::class)]
    private DataType $dataType = DataType::Decimal;

    /**
     * The unit `valueCanonical` is stored in — a symbol from
     * {@see \App\Spec\UnitRegistry}. Empty for text, boolean and ratio.
     */
    #[ORM\Column(length: 16)]
    private string $canonicalUnit = '';

    /**
     * What to *show*, per unit system. Seat height is read in millimetres and
     * inches, not in metres and feet; without these the canonical unit is used
     * for both.
     */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $metricUnit = null;

    #[ORM\Column(length: 16, nullable: true)]
    private ?string $imperialUnit = null;

    /** The convention this attribute's canonical values are measured under. */
    #[ORM\Column(length: 32, enumType: MeasurementConvention::class)]
    private MeasurementConvention $convention = MeasurementConvention::None;

    #[ORM\Column]
    private int $ord = 0;

    /** Whether the comparison view offers this attribute as a row. */
    #[ORM\Column]
    private bool $comparable = true;

    /** Whether the index offers this attribute as a filter. */
    #[ORM\Column]
    private bool $filterable = false;

    /** Sanity bounds for the edit form; null where a bound is meaningless. */
    #[ORM\Column(nullable: true)]
    private ?float $minCanonical = null;

    #[ORM\Column(nullable: true)]
    private ?float $maxCanonical = null;

    /** @var Collection<string, SpecAttributeTranslation> */
    #[ORM\OneToMany(
        targetEntity: SpecAttributeTranslation::class,
        mappedBy: 'attribute',
        cascade: ['persist', 'remove'],
        orphanRemoval: true,
        indexBy: 'locale',
    )]
    private Collection $translations;

    public function __construct()
    {
        $this->translations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroup(): SpecGroup
    {
        return $this->group;
    }

    public function setGroup(SpecGroup $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getDataType(): DataType
    {
        return $this->dataType;
    }

    public function setDataType(DataType $dataType): static
    {
        $this->dataType = $dataType;

        return $this;
    }

    public function getCanonicalUnit(): string
    {
        return $this->canonicalUnit;
    }

    public function setCanonicalUnit(string $unit): static
    {
        $this->canonicalUnit = $unit;

        return $this;
    }

    public function getMetricUnit(): ?string
    {
        return $this->metricUnit;
    }

    public function setMetricUnit(?string $unit): static
    {
        $this->metricUnit = $unit;

        return $this;
    }

    public function getImperialUnit(): ?string
    {
        return $this->imperialUnit;
    }

    public function setImperialUnit(?string $unit): static
    {
        $this->imperialUnit = $unit;

        return $this;
    }

    public function getConvention(): MeasurementConvention
    {
        return $this->convention;
    }

    public function setConvention(MeasurementConvention $convention): static
    {
        $this->convention = $convention;

        return $this;
    }

    public function getOrd(): int
    {
        return $this->ord;
    }

    public function setOrd(int $ord): static
    {
        $this->ord = $ord;

        return $this;
    }

    public function isComparable(): bool
    {
        return $this->comparable;
    }

    public function setComparable(bool $comparable): static
    {
        $this->comparable = $comparable;

        return $this;
    }

    public function isFilterable(): bool
    {
        return $this->filterable;
    }

    public function setFilterable(bool $filterable): static
    {
        $this->filterable = $filterable;

        return $this;
    }

    public function getMinCanonical(): ?float
    {
        return $this->minCanonical;
    }

    public function setMinCanonical(?float $min): static
    {
        $this->minCanonical = $min;

        return $this;
    }

    public function getMaxCanonical(): ?float
    {
        return $this->maxCanonical;
    }

    public function setMaxCanonical(?float $max): static
    {
        $this->maxCanonical = $max;

        return $this;
    }

    /** @return Collection<string, SpecAttributeTranslation> */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    public function getTranslation(string $locale): ?SpecAttributeTranslation
    {
        return $this->translations->get($locale);
    }

    public function addTranslation(SpecAttributeTranslation $translation): static
    {
        $this->translations->set($translation->getLocale(), $translation);
        $translation->setAttribute($this);

        return $this;
    }

    public function __toString(): string
    {
        return $this->slug;
    }
}
