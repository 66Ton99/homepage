<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SourceKind;
use App\Repository\SourceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Where a value came from.
 *
 * Sources age differently and must stay re-checkable. A scanned PDF is frozen
 * and identified by its SHA-256 — the KTM sheet has no text layer at all, so
 * its values were read from page images and a later re-read has to be able to
 * start from the same file. A product page changes without notice and is
 * identified by URL plus the date somebody read it.
 *
 * The document itself is never mirrored or served: facts with a citation, not
 * a reproduction.
 */
#[ORM\Entity(repositoryClass: SourceRepository::class)]
#[ORM\Table(name: 'source')]
#[ORM\Index(name: 'idx_source_sha', columns: ['file_sha256'])]
#[Assert\Callback('validateIdentifiers')]
class Source
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16, enumType: SourceKind::class)]
    private SourceKind $kind = SourceKind::Url;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $title = '';

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank]
    private string $publisher = '';

    #[ORM\Column(length: 1024, nullable: true)]
    #[Assert\Url(requireTld: true)]
    private ?string $url = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Regex('/^[a-f0-9]{64}$/', message: 'source.sha256_format')]
    private ?string $fileSha256 = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private \DateTimeImmutable $retrievedAt;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    public function __construct()
    {
        $this->retrievedAt = new \DateTimeImmutable('today');
    }

    /**
     * An online source without a URL and a file source without a checksum are
     * both uncheckable, which is the one thing a citation has to be.
     */
    public function validateIdentifiers(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): void
    {
        if ($this->kind->requiresUrl() && null === $this->url) {
            $context->buildViolation('source.url_required')->atPath('url')->addViolation();
        }

        if ($this->kind->requiresChecksum() && null === $this->fileSha256) {
            $context->buildViolation('source.checksum_required')->atPath('fileSha256')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): SourceKind
    {
        return $this->kind;
    }

    public function setKind(SourceKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getPublisher(): string
    {
        return $this->publisher;
    }

    public function setPublisher(string $publisher): static
    {
        $this->publisher = $publisher;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getFileSha256(): ?string
    {
        return $this->fileSha256;
    }

    public function setFileSha256(?string $sha): static
    {
        $this->fileSha256 = $sha;

        return $this;
    }

    public function getRetrievedAt(): \DateTimeImmutable
    {
        return $this->retrievedAt;
    }

    public function setRetrievedAt(\DateTimeImmutable $retrievedAt): static
    {
        $this->retrievedAt = $retrievedAt;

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

    /** Stable identity for the importer's idempotency check. */
    public function fingerprint(): string
    {
        return hash('sha256', implode("\0", [
            $this->kind->value,
            $this->title,
            $this->publisher,
            $this->url ?? '',
            $this->fileSha256 ?? '',
            $this->retrievedAt->format('Y-m-d'),
        ]));
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
