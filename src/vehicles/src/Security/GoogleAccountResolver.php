<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Client\Provider\GoogleUser;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Turns a Google identity into one of this wiki's accounts.
 *
 * Three cases, and the order matters:
 *
 * 1. **A known Google id.** Somebody who has signed in this way before.
 * 2. **A known address, no Google id.** Somebody who registered with a
 *    password and is now arriving through Google. The two are linked rather
 *    than duplicated — otherwise their edit history splits in half.
 * 3. **Neither.** A new account, already verified, because Google has verified
 *    the address. That is the whole point of offering this.
 *
 * The address is never enough on its own to *find* an account: matching on it
 * alone would hand somebody's history to whoever is issued that address next.
 * Google's `sub` is what identifies a returning reader; the address only ever
 * links an account that is already provably the same person's.
 */
final readonly class GoogleAccountResolver
{
    public function __construct(
        private EntityManagerInterface $em,
        private AppUserRepository $users,
    ) {
    }

    public function resolve(GoogleUser $google): AppUser
    {
        $googleId = $google->getId();
        $email = mb_strtolower(trim((string) $google->getEmail()), 'UTF-8');

        if (null === $googleId || '' === $email) {
            throw new CustomUserMessageAuthenticationException('account.google_incomplete');
        }

        // Google tells us whether it has actually verified the address. An
        // unverified one is worth no more than a typed-in string, and this
        // wiki's whole reason for wanting a verified address is that an editor
        // can be reached.
        if (true !== ($google->toArray()['email_verified'] ?? null)) {
            throw new CustomUserMessageAuthenticationException('account.google_unverified');
        }

        $existing = $this->users->findOneBy(['googleId' => $googleId]);
        if (null !== $existing) {
            return $existing;
        }

        $byEmail = $this->users->findOneByEmail($email);
        if (null !== $byEmail) {
            // Linking, not creating. Their revisions stay theirs.
            $byEmail->linkGoogle($googleId);
            $byEmail->completeVerification();
            $this->em->flush();

            return $byEmail;
        }

        return $this->create($googleId, $email, (string) $google->getName());
    }

    private function create(string $googleId, string $email, string $name): AppUser
    {
        $user = (new AppUser())
            ->setEmail($email)
            ->setDisplayName($this->availableDisplayName($name, $email))
            ->linkGoogle($googleId);

        // No password at all, rather than a random one nobody knows. An
        // account reached only through Google says so, and the login form
        // refuses it by name instead of by a hash comparison that can never
        // succeed.
        $user->setPassword('');

        // Verified on Google's word, which is what the flow above checked.
        $user->completeVerification();

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * Display names are unique, and Google has no idea about that. Take the
     * name offered, then the local part of the address, then number it.
     */
    private function availableDisplayName(string $preferred, string $email): string
    {
        $candidates = [];

        foreach ([$preferred, explode('@', $email)[0]] as $raw) {
            $clean = trim(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $raw) ?? '');
            if ('' !== $clean) {
                $candidates[] = mb_substr($clean, 0, 64, 'UTF-8');
            }
        }

        $candidates[] = 'editor';

        foreach ($candidates as $candidate) {
            if (null === $this->users->findOneBy(['displayName' => $candidate])) {
                return $candidate;
            }
        }

        $base = mb_substr($candidates[0], 0, 58, 'UTF-8');
        for ($n = 2; $n < 1000; ++$n) {
            $numbered = $base.' '.$n;
            if (null === $this->users->findOneBy(['displayName' => $numbered])) {
                return $numbered;
            }
        }

        // Nine hundred and ninety-eight people called the same thing is not a
        // case worth a cleverer answer than a random suffix.
        return mb_substr($base, 0, 50, 'UTF-8').' '.bin2hex(random_bytes(4));
    }
}
