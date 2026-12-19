<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** The label, unit label and description an attribute carries in one locale. */
#[ORM\Entity]
#[ORM\Table(name: 'spec_attribute_translation')]
#[ORM\UniqueConstraint(name: 'uniq_attribute_locale', columns: ['attribute_id', 'locale'])]
class SpecAttributeTranslation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SpecAttribute::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SpecAttribute $attribute;

    #[ORM\Column(length: 5)]
    #[Assert\Choice(choices: ['en', 'uk'])]
    private string $locale = 'en';

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank]
    private string $label = '';

    /** "kW", "кВт" — the unit as this locale writes it. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $unitLabel = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getUnitLabel(): ?string
    {
        return $this->unitLabel;
    }

    public function setUnitLabel(?string $unitLabel): static
    {
        $this->unitLabel = $unitLabel;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }
}
