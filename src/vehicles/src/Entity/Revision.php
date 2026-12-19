<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RevisionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One edit.
 *
 * Every accepted write appends one of these, carrying author, timestamp,
 * summary, parent and a *complete* JSON snapshot of the vehicle and its
 * values. Diffs are computed between snapshots at render time; a rollback
 * writes an old snapshot forward as a new revision rather than deleting
 * anything.
 *
 * At this scale — hundreds of vehicles, tens of attributes — a snapshot costs
 * kilobytes and buys exact restores, an audit trail that survives schema
 * drift, and a one-query mass revert of a spammer. Field-level deltas would be
 * smaller and much harder to be sure about.
 */
#[ORM\Entity(repositoryClass: RevisionRepository::class)]
#[ORM\Table(name: 'revision')]
#[ORM\Index(name: 'idx_revision_vehicle_created', columns: ['vehicle_id', 'created_at'])]
#[ORM\Index(name: 'idx_revision_author', columns: ['author_id', 'created_at'])]
class Revision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    /** Null only for revisions the importer wrote. */
    #[ORM\ManyToOne(targetEntity: AppUser::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?AppUser $author = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $parent = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'revision.summary_required')]
    #[Assert\Length(max: 255)]
    private string $summary = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $snapshot = [];

    #[ORM\Column]
    private bool $isRollback = false;

    /** The revision a rollback put back, for the history entry to name. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'restored_revision_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $restoredRevision = null;

    /**
     * A keyed hash of the author's IP, never the address itself. Enough to
     * recognise one abuser across accounts; not a log of where readers live.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $ipHash = null;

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

    public function getAuthor(): ?AppUser
    {
        return $this->author;
    }

    public function setAuthor(?AppUser $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $at): static
    {
        $this->createdAt = $at;

        return $this;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    /** @return array<string, mixed> */
    public function getSnapshot(): array
    {
        return $this->snapshot;
    }

    /** @param array<string, mixed> $snapshot */
    public function setSnapshot(array $snapshot): static
    {
        $this->snapshot = $snapshot;

        return $this;
    }

    public function isRollback(): bool
    {
        return $this->isRollback;
    }

    public function setRollback(bool $isRollback): static
    {
        $this->isRollback = $isRollback;

        return $this;
    }

    public function getRestoredRevision(): ?self
    {
        return $this->restoredRevision;
    }

    public function setRestoredRevision(?self $revision): static
    {
        $this->restoredRevision = $revision;
        $this->isRollback = null !== $revision;

        return $this;
    }

    public function getIpHash(): ?string
    {
        return $this->ipHash;
    }

    public function setIpHash(?string $hash): static
    {
        $this->ipHash = $hash;

        return $this;
    }

    /**
     * The ETag material for a page rendered from this revision. Cheap, stable
     * and changes on every accepted write, which is the whole contract.
     */
    public function validator(): string
    {
        return $this->id.'-'.$this->createdAt->getTimestamp();
    }
}
