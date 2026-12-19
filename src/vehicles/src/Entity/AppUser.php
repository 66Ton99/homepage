<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AppUserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An account.
 *
 * Anyone reads without one. Editing needs a verified one. Blocking is a
 * timestamp rather than a deletion: authorship stays attributed in every
 * revision the account wrote, because history that quietly loses its author is
 * not an audit trail.
 *
 * Named `AppUser` rather than `User` because `user` is reserved in MySQL and
 * the table would need quoting everywhere.
 */
#[ORM\Entity(repositoryClass: AppUserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'uniq_user_display_name', columns: ['display_name'])]
#[ORM\UniqueConstraint(name: 'uniq_user_google_id', columns: ['google_id'])]
#[UniqueEntity(fields: ['email'], message: 'account.email_taken')]
#[UniqueEntity(fields: ['displayName'], message: 'account.name_taken')]
class AppUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string ROLE_EDITOR = 'ROLE_EDITOR';
    public const string ROLE_MODERATOR = 'ROLE_MODERATOR';
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 64)]
    #[Assert\Regex('/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/u', message: 'account.name_format')]
    private string $displayName = '';

    /**
     * Roles granted on top of the implicit ones. `ROLE_USER` and, once
     * verified, `ROLE_EDITOR` are added by {@see getRoles()} rather than
     * stored, so verification cannot drift out of sync with rights.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    /**
     * Empty for an account that only ever signs in with Google.
     *
     * Symfony's password hasher is never asked to verify an empty hash — the
     * form authenticator refuses the account before that, so there is no
     * "empty password matches" path to get wrong.
     */
    #[ORM\Column(length: 255)]
    private string $password = '';

    /**
     * Google's `sub` claim: stable, unique, and not the e-mail address.
     *
     * Matching on the address alone would hand an account to anybody who ever
     * gets that address issued to them; `sub` is the identifier Google
     * promises never to reuse.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $googleId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $verifiedAt = null;

    /**
     * The outstanding verification link, as a hash.
     *
     * Stored hashed for the same reason a password is: a database dump should
     * not hand somebody a working link into an account. Single-use — it is
     * cleared the moment it is spent — and expiring, so an old mail in a
     * mailbox stops being a key.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $verificationTokenHash = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $verificationExpiresAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $verificationSentAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $blockedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $blockedReason = null;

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

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(trim($email), 'UTF-8');

        return $this;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): static
    {
        $this->displayName = $displayName;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        // Editing rights follow verification. An unverified account can log in
        // and read its own page; it cannot write.
        if ($this->isVerified() && !$this->isBlocked()) {
            $roles[] = self::ROLE_EDITOR;
        }

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_filter(
            array_unique($roles),
            static fn (string $r): bool => 'ROLE_USER' !== $r && self::ROLE_EDITOR !== $r,
        ));

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hash): static
    {
        $this->password = $hash;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getGoogleId(): ?string
    {
        return $this->googleId;
    }

    public function linkGoogle(string $googleId): static
    {
        $this->googleId = $googleId;

        return $this;
    }

    /** An account with no password can only be reached through Google. */
    public function hasPassword(): bool
    {
        return '' !== $this->password;
    }

    public function getVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->verifiedAt;
    }

    public function verify(?\DateTimeImmutable $at = null): static
    {
        $this->verifiedAt ??= $at ?? new \DateTimeImmutable();

        return $this;
    }

    public function isVerified(): bool
    {
        return null !== $this->verifiedAt;
    }

    /** Replace any outstanding link with a new one. */
    public function startVerification(string $token, \DateTimeImmutable $expiresAt): static
    {
        $this->verificationTokenHash = hash('sha256', $token);
        $this->verificationExpiresAt = $expiresAt;
        $this->verificationSentAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * Whether this token is the outstanding one and still in date.
     *
     * Compared in constant time — the hash is short and the comparison is
     * cheap, and a timing oracle on a verification token is a real, if
     * tedious, way in.
     */
    public function verificationMatches(string $token, ?\DateTimeImmutable $now = null): bool
    {
        if (null === $this->verificationTokenHash || null === $this->verificationExpiresAt) {
            return false;
        }

        if ($this->verificationExpiresAt <= ($now ?? new \DateTimeImmutable())) {
            return false;
        }

        return hash_equals($this->verificationTokenHash, hash('sha256', $token));
    }

    public function hasOutstandingVerification(): bool
    {
        return null !== $this->verificationTokenHash;
    }

    public function getVerificationSentAt(): ?\DateTimeImmutable
    {
        return $this->verificationSentAt;
    }

    /** Spend the link: verified, and the token gone. */
    public function completeVerification(?\DateTimeImmutable $at = null): static
    {
        $this->verify($at);
        $this->verificationTokenHash = null;
        $this->verificationExpiresAt = null;

        return $this;
    }

    public function getBlockedAt(): ?\DateTimeImmutable
    {
        return $this->blockedAt;
    }

    public function block(string $reason, ?\DateTimeImmutable $at = null): static
    {
        $this->blockedAt = $at ?? new \DateTimeImmutable();
        $this->blockedReason = $reason;

        return $this;
    }

    public function unblock(): static
    {
        $this->blockedAt = null;
        $this->blockedReason = null;

        return $this;
    }

    public function isBlocked(): bool
    {
        return null !== $this->blockedAt;
    }

    public function getBlockedReason(): ?string
    {
        return $this->blockedReason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Accounts younger than this are throttled harder than established ones.
     */
    public function isNew(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $this->createdAt > $now->modify('-7 days');
    }

    public function __toString(): string
    {
        return $this->displayName;
    }
}
