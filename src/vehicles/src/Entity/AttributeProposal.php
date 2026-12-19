<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DataType;
use App\Repository\AttributeProposalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An editor asking for an attribute the registry does not have.
 *
 * `spec-model` / *Editing an unregistered attribute*: the edit form offers
 * only registered attributes and a "propose an attribute" path, and the
 * proposal is a moderator action rather than a silent insert. This is the
 * queue between the two.
 *
 * It exists because the alternative — letting an editor type a name — is what
 * the whole registry is built to prevent. Two people recording the same
 * quantity under two names is not a tidiness problem; it is two bikes that can
 * never be compared.
 */
#[ORM\Entity(repositoryClass: AttributeProposalRepository::class)]
#[ORM\Table(name: 'attribute_proposal')]
#[ORM\Index(name: 'idx_proposal_open', columns: ['decided_at'])]
class AttributeProposal
{
    public const string PENDING = 'pending';
    public const string ACCEPTED = 'accepted';
    public const string DECLINED = 'declined';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: AppUser::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?AppUser $proposer = null;

    /** The slug it would get. Checked against the registry before it is offered. */
    #[ORM\Column(length: 64)]
    #[Assert\NotBlank(message: 'proposal.slug_required')]
    #[Assert\Regex('/^[a-z0-9]+(?:_[a-z0-9]+)*$/', message: 'attribute.slug_format')]
    #[Assert\Length(max: 64)]
    private string $slug = '';

    #[ORM\Column(length: 128)]
    #[Assert\NotBlank(message: 'proposal.label_required')]
    #[Assert\Length(max: 128)]
    private string $label = '';

    #[ORM\Column(length: 48)]
    #[Assert\NotBlank]
    private string $groupSlug = '';

    #[ORM\Column(length: 16, enumType: DataType::class)]
    private DataType $dataType = DataType::Text;

    /** Suggested canonical unit; empty for text, boolean and ratio. */
    #[ORM\Column(length: 16)]
    private string $canonicalUnit = '';

    /**
     * Why the wiki needs it, and the value that could not be recorded without
     * it. A proposal with no example is a proposal nobody can judge.
     */
    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'proposal.rationale_required')]
    #[Assert\Length(min: 10, max: 2000, minMessage: 'proposal.rationale_short')]
    private string $rationale = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $exampleValue = null;

    /** Which vehicle prompted it, so a moderator can see the case. */
    #[ORM\ManyToOne(targetEntity: Vehicle::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(length: 16, options: ['default' => self::PENDING])]
    private string $status = self::PENDING;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne(targetEntity: AppUser::class)]
    #[ORM\JoinColumn(name: 'decided_by_id', nullable: true, onDelete: 'SET NULL')]
    private ?AppUser $decidedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decisionNote = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProposer(): ?AppUser
    {
        return $this->proposer;
    }

    public function setProposer(?AppUser $proposer): static
    {
        $this->proposer = $proposer;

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

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getGroupSlug(): string
    {
        return $this->groupSlug;
    }

    public function setGroupSlug(string $groupSlug): static
    {
        $this->groupSlug = $groupSlug;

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

    public function getRationale(): string
    {
        return $this->rationale;
    }

    public function setRationale(string $rationale): static
    {
        $this->rationale = $rationale;

        return $this;
    }

    public function getExampleValue(): ?string
    {
        return $this->exampleValue;
    }

    public function setExampleValue(?string $value): static
    {
        $this->exampleValue = $value;

        return $this;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return self::PENDING === $this->status;
    }

    public function isAccepted(): bool
    {
        return self::ACCEPTED === $this->status;
    }

    public function decide(string $status, AppUser $by, ?string $note = null): static
    {
        $this->status = $status;
        $this->decidedBy = $by;
        $this->decidedAt = new \DateTimeImmutable();
        $this->decisionNote = $note;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?AppUser
    {
        return $this->decidedBy;
    }

    public function getDecisionNote(): ?string
    {
        return $this->decisionNote;
    }
}
