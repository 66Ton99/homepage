<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\AppUser;
use App\Security\GoogleAccountResolver;
use App\Tests\Support\DatabaseTestCase;
use League\OAuth2\Client\Provider\GoogleUser;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * What a Google identity becomes.
 *
 * The interesting cases are not the happy one. They are: a returning reader
 * whose address Google has since changed, somebody who registered with a
 * password and now arrives through Google, and an address Google itself has
 * not verified.
 */
final class GoogleAccountResolverTest extends DatabaseTestCase
{
    private GoogleAccountResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = self::getContainer()->get(GoogleAccountResolver::class);
    }

    public function testAFirstSignInCreatesAVerifiedAccountThatCanEdit(): void
    {
        $user = $this->resolver->resolve($this->google('1001', 'new@example.test', 'New Person'));

        self::assertSame('new@example.test', $user->getEmail());
        self::assertSame('New Person', $user->getDisplayName());
        self::assertSame('1001', $user->getGoogleId());

        // Google verified the address, which is the whole reason this is worth
        // offering: no round trip through a mailbox.
        self::assertTrue($user->isVerified());
        self::assertContains(AppUser::ROLE_EDITOR, $user->getRoles());

        // No password at all, rather than a random one nobody knows.
        self::assertFalse($user->hasPassword());
    }

    public function testSigningInTwiceReturnsTheSameAccount(): void
    {
        $first = $this->resolver->resolve($this->google('1002', 'again@example.test', 'Again'));
        $this->em->clear();
        $second = $this->resolver->resolve($this->google('1002', 'again@example.test', 'Again'));

        self::assertSame($first->getId(), $second->getId());
    }

    /**
     * A reader who registered with a password and now arrives through Google
     * keeps the one account — and with it, their revisions.
     */
    public function testAnExistingPasswordAccountIsLinkedRatherThanDuplicated(): void
    {
        $existing = $this->makeUser('both@example.test', 'Both Ways');
        $existingId = $existing->getId();
        $this->em->clear();

        $resolved = $this->resolver->resolve($this->google('1003', 'both@example.test', 'Both Ways'));

        self::assertSame($existingId, $resolved->getId(), 'linked, not duplicated');
        self::assertSame('1003', $resolved->getGoogleId());
        self::assertTrue($resolved->hasPassword(), 'and the password still works');
        self::assertCount(1, $this->em->getRepository(AppUser::class)->findBy(['email' => 'both@example.test']));
    }

    /**
     * The Google id is what identifies a returning reader, not the address.
     * Google lets an address move between accounts; `sub` does not move.
     */
    public function testTheGoogleIdWinsOverTheAddress(): void
    {
        $first = $this->resolver->resolve($this->google('1004', 'old@example.test', 'Mover'));
        $this->em->clear();

        // Same person, address changed at Google.
        $again = $this->resolver->resolve($this->google('1004', 'new-address@example.test', 'Mover'));

        self::assertSame($first->getId(), $again->getId());
    }

    /** An address Google has not verified is worth no more than a typed string. */
    public function testAnUnverifiedGoogleAddressIsRefused(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->resolver->resolve($this->google('1005', 'unverified@example.test', 'Nope', verified: false));
    }

    public function testAnIdentityWithNoAddressIsRefused(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->resolver->resolve($this->google('1006', '', 'No Address'));
    }

    /** Display names are unique; Google has no idea about that. */
    public function testAClashingDisplayNameIsMadeUnique(): void
    {
        $this->makeUser('taken@example.test', 'Anton');
        $this->em->clear();

        $user = $this->resolver->resolve($this->google('1007', 'anton.other@example.test', 'Anton'));

        self::assertNotSame('Anton', $user->getDisplayName());
        self::assertNotSame('', $user->getDisplayName());
    }

    /** A blocked account stays blocked, whichever door it arrives at. */
    public function testGoogleDoesNotUnblockABlockedAccount(): void
    {
        $blocked = $this->makeUser('blocked@example.test', 'Blocked');
        $blocked->block('abuse');
        $this->em->flush();
        $this->em->clear();

        $resolved = $this->resolver->resolve($this->google('1008', 'blocked@example.test', 'Blocked'));

        self::assertTrue($resolved->isBlocked());
        self::assertNotContains(AppUser::ROLE_EDITOR, $resolved->getRoles(), 'and it still cannot edit');
    }

    private function google(string $id, string $email, string $name, bool $verified = true): GoogleUser
    {
        return new GoogleUser([
            'sub' => $id,
            'email' => $email,
            'email_verified' => $verified,
            'name' => $name,
        ]);
    }
}
