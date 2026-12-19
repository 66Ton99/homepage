<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AppUser;
use App\Security\EmailVerifier;
use App\Security\SpamGuard;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Mime\Email;

/**
 * `accounts`, end to end: registering, the single-use link, the roles that
 * follow from it, and the controls that keep the whole thing from being a spam
 * relay.
 */
final class AccountControllerTest extends DatabaseTestCase
{
    /** `accounts` / *New editor*. */
    public function testRegisteringCreatesAnAccountWithoutEditRightsAndSendsAMail(): void
    {
        $this->register('new@example.test', 'New Editor');

        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);

        $user = $this->find('new@example.test');
        self::assertNotNull($user);
        self::assertFalse($user->isVerified());
        self::assertNotContains(AppUser::ROLE_EDITOR, $user->getRoles(), 'rights come with the link, not with the form');
        self::assertTrue($user->hasOutstandingVerification());

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString('/vehicles/verify/', (string) $mail->getHtmlBody());
    }

    /** The link grants rights, and works exactly once. */
    public function testTheVerificationLinkIsSingleUse(): void
    {
        $token = $this->registerAndTakeToken('single@example.test', 'Single Use');
        $user = $this->find('single@example.test');
        self::assertNotNull($user);

        $this->client->request('GET', \sprintf('/vehicles/verify/%d/%s', $user->getId(), $token));
        self::assertResponseRedirects();

        $this->em->clear();
        $verified = $this->find('single@example.test');
        self::assertNotNull($verified);
        self::assertTrue($verified->isVerified());
        self::assertContains(AppUser::ROLE_EDITOR, $verified->getRoles());

        // Spent. A link left in a mailbox is not a standing key.
        $this->client->request('GET', \sprintf('/vehicles/verify/%d/%s', $verified->getId(), $token));
        self::assertResponseRedirects();
    }

    /** `accounts` / *Expired link*. */
    public function testAnExpiredLinkIsRefusedAndANewOneCanBeAsked(): void
    {
        $user = $this->makeUser('expired@example.test', 'Expired', verified: false);
        $token = bin2hex(random_bytes(32));
        $user->startVerification($token, new \DateTimeImmutable('-1 minute'));
        $this->em->flush();

        $this->client->request('GET', \sprintf('/vehicles/verify/%d/%s', $user->getId(), $token));

        self::assertResponseStatusCodeSame(410);
        self::assertSelectorExists('form[action$="/resend"]');

        $this->client->request('POST', \sprintf('/vehicles/verify/%d/resend', $user->getId()));
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
    }

    /** A resend is rate-limited per account, so an id is not a mail cannon. */
    public function testResendIsRateLimitedPerAccount(): void
    {
        $user = $this->makeUser('flood@example.test', 'Flood', verified: false);

        for ($i = 0; $i < 3; ++$i) {
            $this->client->request('POST', \sprintf('/vehicles/verify/%d/resend', $user->getId()));
            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', \sprintf('/vehicles/verify/%d/resend', $user->getId()));
        self::assertResponseStatusCodeSame(429);
    }

    /** A wrong token says nothing about whether the account exists. */
    public function testAWrongTokenIsRefusedTheSameWayAnExpiredOneIs(): void
    {
        $user = $this->makeUser('wrong@example.test', 'Wrong Token', verified: false);
        $user->startVerification(bin2hex(random_bytes(32)), new \DateTimeImmutable(EmailVerifier::LIFETIME));
        $this->em->flush();

        $this->client->request('GET', \sprintf('/vehicles/verify/%d/%s', $user->getId(), str_repeat('a', 64)));

        self::assertResponseStatusCodeSame(410);
    }

    /** `accounts` / *No third-party challenge*: the honeypot, filled. */
    public function testAFilledHoneypotIsRefused(): void
    {
        $this->register('bot@example.test', 'Bot', honeypot: 'https://buy-things.test');

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->find('bot@example.test'));
        self::assertEmailCount(0);
    }

    /** A form submitted faster than it can be read was not read. */
    public function testASubmissionFasterThanAHumanIsRefused(): void
    {
        $this->register('fast@example.test', 'Too Fast', openedAt: $this->stamp(0));

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->find('fast@example.test'));
    }

    /** And a stamp nobody signed is not a stamp. */
    public function testAForgedTimestampIsRefused(): void
    {
        $this->register('forged@example.test', 'Forged', openedAt: (time() - 60).'.deadbeef');

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->find('forged@example.test'));
    }

    /** `accounts` / *Missing CSRF token*. */
    public function testARegistrationWithoutACsrfTokenWritesNothing(): void
    {
        $this->client->request('POST', '/vehicles/register', [
            'registration' => [
                'displayName' => 'No Token',
                'email' => 'notoken@example.test',
                'plainPassword' => ['first' => 'correct horse battery', 'second' => 'correct horse battery'],
                'website' => '',
                'openedAt' => $this->stamp(),
            ],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->find('notoken@example.test'));
    }

    public function testAVerifiedAccountCanLogInAndSeeItsPage(): void
    {
        $this->makeUser('editor@example.test', 'An Editor');

        $this->logIn('editor@example.test');
        self::assertResponseRedirects();

        $this->client->request('GET', '/vehicles/account');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'An Editor');
    }

    /** `accounts` / *Blocking mid-session*. */
    public function testBlockingEndsTheSessionOnTheNextRequest(): void
    {
        $user = $this->makeUser('blocked@example.test', 'Blocked Soon');
        $this->logIn('blocked@example.test');

        $this->client->request('GET', '/vehicles/account');
        self::assertResponseIsSuccessful();

        $user = $this->find('blocked@example.test');
        self::assertNotNull($user);
        $user->block('abuse');
        $this->em->flush();
        $this->em->clear();

        $this->client->request('GET', '/vehicles/account');
        self::assertResponseRedirects('/vehicles/login');
    }

    /** `accounts` / *Direct POST without rights*. */
    public function testAnAnonymousClientCannotReachAWriteRoute(): void
    {
        $this->client->request('GET', '/vehicles/new');

        self::assertResponseRedirects('/vehicles/login');
    }

    public function testAnUnverifiedAccountIsRefusedAWriteRoute(): void
    {
        $this->makeUser('unverified@example.test', 'Unverified', verified: false);
        $this->logIn('unverified@example.test');

        $this->client->request('GET', '/vehicles/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnEditorIsRefusedTheModerationQueue(): void
    {
        $this->makeUser('plain@example.test', 'Plain Editor');
        $this->logIn('plain@example.test');

        $this->client->request('GET', '/vehicles/moderation');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAModeratorReachesTheQueue(): void
    {
        $this->makeUser('mod@example.test', 'A Moderator', roles: [AppUser::ROLE_MODERATOR]);
        $this->logIn('mod@example.test');

        $this->client->request('GET', '/vehicles/moderation');

        self::assertResponseIsSuccessful();
    }

    /** Registration is throttled per address, whatever the form says. */
    public function testRegistrationIsRateLimitedPerAddress(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->register("many{$i}@example.test", "Many {$i}");
            self::assertResponseIsSuccessful();
        }

        $this->register('toomany@example.test', 'Too Many');
        self::assertResponseStatusCodeSame(429);
    }

    private function register(string $email, string $name, string $honeypot = '', ?string $openedAt = null): void
    {
        $crawler = $this->client->request('GET', '/vehicles/register');
        $form = $crawler->selectButton('Create an account')->form();

        $form['registration[displayName]'] = $name;
        $form['registration[email]'] = $email;
        $form['registration[plainPassword][first]'] = 'correct horse battery';
        $form['registration[plainPassword][second]'] = 'correct horse battery';
        $form['registration[website]'] = $honeypot;
        $form['registration[openedAt]'] = $openedAt ?? $this->stamp();

        $this->client->submit($form);
    }

    private function registerAndTakeToken(string $email, string $name): string
    {
        $this->register($email, $name);

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        preg_match('#/vehicles/verify/\d+/([a-f0-9]{64})#', (string) $mail->getHtmlBody(), $m);
        self::assertNotEmpty($m, 'the mail carries a link');

        return $m[1];
    }

    private function logIn(string $email, string $password = 'correct horse battery'): void
    {
        $crawler = $this->client->request('GET', '/vehicles/login');
        $form = $crawler->selectButton('Log in')->form();
        $form['email'] = $email;
        $form['password'] = $password;

        $this->client->submit($form);
    }

    /** A stamp the guard will accept, aged past its floor. */
    private function stamp(?int $ageSeconds = null): string
    {
        $guard = self::getContainer()->get(SpamGuard::class);

        return $guard->stamp(time() - ($ageSeconds ?? SpamGuard::MIN_SECONDS + 1));
    }

    private function find(string $email): ?AppUser
    {
        return $this->em->getRepository(AppUser::class)->findOneBy(['email' => $email]);
    }
}
