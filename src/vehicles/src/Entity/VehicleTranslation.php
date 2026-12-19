<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A vehicle's prose in one locale.
 *
 * `translatedFromRevision` is what makes "this translation is out of date"
 * answerable: it records which English revision the Ukrainian text was written
 * against, so the page can compare it against the current one and link the
 * diff of what changed rather than silently showing stale prose.
 */
#[ORM\Entity]
#[ORM\Table(name: 'vehicle_translation')]
#[ORM\UniqueConstraint(name: 'uniq_vehicle_locale', columns: ['vehicle_id', 'locale'])]
class VehicleTranslation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(length: 5)]
    #[Assert\Choice(choices: ['en', 'uk'])]
    private string $locale = 'en';

    /** One paragraph, shown under the heading and used as the meta description. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 400)]
    private ?string $intro = null;

    /**
     * The article, in the restricted markup of
     * {@see \App\Wiki\MarkupSanitiser} — never raw HTML.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    #[ORM\ManyToOne(targetEntity: Revision::class)]
    #[ORM\JoinColumn(name: 'translated_from_revision_id', nullable: true, onDelete: 'SET NULL')]
    private ?Revision $translatedFromRevision = null;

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

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getIntro(): ?string
    {
        return $this->intro;
    }

    public function setIntro(?string $intro): static
    {
        $this->intro = $intro;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    public function getTranslatedFromRevision(): ?Revision
    {
        return $this->translatedFromRevision;
    }

    public function setTranslatedFromRevision(?Revision $revision): static
    {
        $this->translatedFromRevision = $revision;

        return $this;
    }

    public function isEmpty(): bool
    {
        return null === $this->intro && null === $this->body;
    }

    /**
     * Out of date when the vehicle has moved on since this text was written.
     * A translation with no recorded base revision is treated as current — it
     * predates the tracking, and crying wolf on every old page helps nobody.
     */
    public function isStale(): bool
    {
        $base = $this->translatedFromRevision;
        $current = $this->vehicle->getCurrentRevision();

        if (null === $base || null === $current) {
            return false;
        }

        return $base->getId() !== $current->getId();
    }
}
