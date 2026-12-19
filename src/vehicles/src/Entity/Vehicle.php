<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Repository\VehicleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One vehicle: a manufacturer, a model name and a model year.
 *
 * The slug is unique within the manufacturer, not globally — two makes may
 * both have a "300" — and once published it never changes silently: a rename
 * leaves a {@see VehicleSlugAlias} behind so the old URL keeps resolving.
 */
#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[ORM\Table(name: 'vehicle')]
#[ORM\UniqueConstraint(name: 'uniq_vehicle_make_slug', columns: ['make_id', 'slug'])]
#[ORM\Index(name: 'idx_vehicle_status', columns: ['status'])]
#[ORM\Index(name: 'idx_vehicle_category', columns: ['category'])]
#[ORM\Index(name: 'idx_vehicle_propulsion', columns: ['propulsion'])]
#[ORM\HasLifecycleCallbacks]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Make::class, inversedBy: 'vehicles')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Make $make;

    #[ORM\Column(length: 96)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 96)]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'slug.format')]
    private string $slug = '';

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 128)]
    private string $name = '';

    /**
     * Nullable because a model year is a fact like any other and may be
     * unknown — Stark does not publish one for the VARG EX.
     */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1885, max: 2100)]
    private ?int $modelYear = null;

    #[ORM\Column(length: 32, enumType: VehicleCategory::class)]
    #[Assert\NotNull]
    private VehicleCategory $category = VehicleCategory::Enduro;

    #[ORM\Column(length: 32, enumType: PropulsionType::class)]
    #[Assert\NotNull]
    private PropulsionType $propulsion = PropulsionType::Electric;

    #[ORM\Column(length: 16, enumType: VehicleStatus::class)]
    private VehicleStatus $status = VehicleStatus::Draft;

    /**
     * The revision this vehicle currently reads as. Also the page's cache
     * validator: an edit moves this pointer, which is what makes a stale 304
     * impossible.
     */
    #[ORM\ManyToOne(targetEntity: Revision::class)]
    #[ORM\JoinColumn(name: 'current_revision_id', nullable: true, onDelete: 'SET NULL')]
    private ?Revision $currentRevision = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, VehicleVariant> */
    #[ORM\OneToMany(targetEntity: VehicleVariant::class, mappedBy: 'vehicle', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ord' => 'ASC'])]
    private Collection $variants;

    /** @var Collection<int, VehicleSpecValue> */
    #[ORM\OneToMany(targetEntity: VehicleSpecValue::class, mappedBy: 'vehicle', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $specValues;

    /** @var Collection<string, VehicleTranslation> */
    #[ORM\OneToMany(targetEntity: VehicleTranslation::class, mappedBy: 'vehicle', cascade: ['persist', 'remove'], orphanRemoval: true, indexBy: 'locale')]
    private Collection $translations;

    /** @var Collection<int, VehicleImage> */
    #[ORM\OneToMany(targetEntity: VehicleImage::class, mappedBy: 'vehicle', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $images;

    /** @var Collection<int, VehicleSlugAlias> */
    #[ORM\OneToMany(targetEntity: VehicleSlugAlias::class, mappedBy: 'vehicle', cascade: ['persist', 'remove'])]
    private Collection $slugAliases;

    public function __construct()
    {
        $this->variants = new ArrayCollection();
        $this->specValues = new ArrayCollection();
        $this->translations = new ArrayCollection();
        $this->images = new ArrayCollection();
        $this->slugAliases = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMake(): Make
    {
        return $this->make;
    }

    public function setMake(Make $make): static
    {
        $this->make = $make;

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

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getModelYear(): ?int
    {
        return $this->modelYear;
    }

    public function setModelYear(?int $modelYear): static
    {
        $this->modelYear = $modelYear;

        return $this;
    }

    public function getCategory(): VehicleCategory
    {
        return $this->category;
    }

    public function setCategory(VehicleCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getPropulsion(): PropulsionType
    {
        return $this->propulsion;
    }

    public function setPropulsion(PropulsionType $propulsion): static
    {
        $this->propulsion = $propulsion;

        return $this;
    }

    public function getStatus(): VehicleStatus
    {
        return $this->status;
    }

    public function setStatus(VehicleStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isPublished(): bool
    {
        return VehicleStatus::Published === $this->status;
    }

    public function getCurrentRevision(): ?Revision
    {
        return $this->currentRevision;
    }

    public function setCurrentRevision(?Revision $revision): static
    {
        $this->currentRevision = $revision;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return Collection<int, VehicleVariant> */
    public function getVariants(): Collection
    {
        return $this->variants;
    }

    public function addVariant(VehicleVariant $variant): static
    {
        if (!$this->variants->contains($variant)) {
            $this->variants->add($variant);
            $variant->setVehicle($this);
        }

        return $this;
    }

    public function removeVariant(VehicleVariant $variant): static
    {
        $this->variants->removeElement($variant);

        return $this;
    }

    /** @return Collection<int, VehicleSpecValue> */
    public function getSpecValues(): Collection
    {
        return $this->specValues;
    }

    public function addSpecValue(VehicleSpecValue $value): static
    {
        if (!$this->specValues->contains($value)) {
            $this->specValues->add($value);
            $value->setVehicle($this);
        }

        return $this;
    }

    public function removeSpecValue(VehicleSpecValue $value): static
    {
        $this->specValues->removeElement($value);

        return $this;
    }

    /** @return Collection<string, VehicleTranslation> */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    public function getTranslation(string $locale): ?VehicleTranslation
    {
        return $this->translations->get($locale);
    }

    public function addTranslation(VehicleTranslation $translation): static
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->set($translation->getLocale(), $translation);
            $translation->setVehicle($this);
        }

        return $this;
    }

    /** @return Collection<int, VehicleImage> */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addImage(VehicleImage $image): static
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
            $image->setVehicle($this);
        }

        return $this;
    }

    /** @return Collection<int, VehicleSlugAlias> */
    public function getSlugAliases(): Collection
    {
        return $this->slugAliases;
    }

    /** "ktm/freeride-e-2027" — the pair that addresses this vehicle in a URL. */
    public function getPath(): string
    {
        return $this->make->getSlug().'/'.$this->slug;
    }

    public function __toString(): string
    {
        return trim($this->make->getName().' '.$this->name);
    }
}
