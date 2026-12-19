<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An image, and the licence that makes publishing it legal.
 *
 * Every field but `permissionRef` is required, because an image without a
 * licence, an author and a source URL cannot be published at all — a
 * manufacturer press photo is exactly the case this refuses. `permissionRef`
 * points at written permission where the licence alone would not be enough.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vehicle_image')]
class VehicleImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class, inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $path = '';

    /** An SPDX identifier, or the wording of the permission granted. */
    #[ORM\Column(length: 64)]
    #[Assert\NotBlank(message: 'image.licence_required')]
    private string $license = '';

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank(message: 'image.author_required')]
    private string $author = '';

    #[ORM\Column(length: 1024)]
    #[Assert\NotBlank(message: 'image.source_required')]
    #[Assert\Url(requireTld: true)]
    private string $sourceUrl = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $permissionRef = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $caption = null;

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

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): static
    {
        $this->path = $path;

        return $this;
    }

    public function getLicense(): string
    {
        return $this->license;
    }

    public function setLicense(string $license): static
    {
        $this->license = $license;

        return $this;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function setAuthor(string $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getSourceUrl(): string
    {
        return $this->sourceUrl;
    }

    public function setSourceUrl(string $url): static
    {
        $this->sourceUrl = $url;

        return $this;
    }

    public function getPermissionRef(): ?string
    {
        return $this->permissionRef;
    }

    public function setPermissionRef(?string $ref): static
    {
        $this->permissionRef = $ref;

        return $this;
    }

    public function getCaption(): ?string
    {
        return $this->caption;
    }

    public function setCaption(?string $caption): static
    {
        $this->caption = $caption;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
