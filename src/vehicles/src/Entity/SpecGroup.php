<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SpecGroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * A section of the specification table — engine, chassis, suspension.
 *
 * Where a source *prints* an attribute is presentation, not structure: KTM
 * prints the steering head angle under both CHASSIS and SUSPENSION with the
 * same value. One registry entry, one group.
 */
#[ORM\Entity(repositoryClass: SpecGroupRepository::class)]
#[ORM\Table(name: 'spec_group')]
#[ORM\UniqueConstraint(name: 'uniq_spec_group_slug', columns: ['slug'])]
class SpecGroup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 48)]
    private string $slug = '';

    #[ORM\Column]
    private int $ord = 0;

    /** @var Collection<int, SpecAttribute> */
    #[ORM\OneToMany(targetEntity: SpecAttribute::class, mappedBy: 'group')]
    #[ORM\OrderBy(['ord' => 'ASC'])]
    private Collection $attributes;

    public function __construct()
    {
        $this->attributes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getOrd(): int
    {
        return $this->ord;
    }

    public function setOrd(int $ord): static
    {
        $this->ord = $ord;

        return $this;
    }

    /** @return Collection<int, SpecAttribute> */
    public function getAttributes(): Collection
    {
        return $this->attributes;
    }

    /** Translation key for the section heading. */
    public function labelKey(): string
    {
        return 'group.'.$this->slug;
    }

    public function __toString(): string
    {
        return $this->slug;
    }
}
