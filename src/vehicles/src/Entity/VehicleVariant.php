<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A power level, trim or market version of one model year.
 *
 * Stark's `60 / 80 hp` is two bikes' worth of numbers under one model name —
 * not a range, and not two vehicles. Shared values hang off the vehicle;
 * values that differ hang off a variant and get their own column on the page.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vehicle_variant')]
#[ORM\UniqueConstraint(name: 'uniq_variant_vehicle_slug', columns: ['vehicle_id', 'slug'])]
class VehicleVariant
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class, inversedBy: 'variants')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'slug.format')]
    private string $slug = '';

    #[ORM\Column(length: 96)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column]
    private int $ord = 0;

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

    public function getOrd(): int
    {
        return $this->ord;
    }

    public function setOrd(int $ord): static
    {
        $this->ord = $ord;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
