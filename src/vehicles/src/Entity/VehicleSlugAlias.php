<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A slug a vehicle used to answer to.
 *
 * `vehicle-catalog` / *Slug stability*: a published vehicle's slug never
 * changes silently. A rename leaves the previous slug here permanently, so the
 * old URL keeps answering `301`, and the uniqueness constraint below is what
 * stops the freed slug ever being handed to a different vehicle.
 *
 * Not in design.md's data model — it is what that requirement needs to be
 * implementable, and it is the smallest thing that satisfies both halves of
 * it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vehicle_slug_alias')]
#[ORM\UniqueConstraint(name: 'uniq_alias_make_slug', columns: ['make_id', 'slug'])]
class VehicleSlugAlias
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Denormalised from the vehicle so the constraint can be "unique within a
     * manufacturer" without a join, and so an alias survives a vehicle moving
     * between makes.
     */
    #[ORM\ManyToOne(targetEntity: Make::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Make $make;

    #[ORM\Column(length: 96)]
    private string $slug = '';

    #[ORM\ManyToOne(targetEntity: Vehicle::class, inversedBy: 'slugAliases')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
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

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
