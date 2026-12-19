<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AppUser;
use App\Enum\VehicleStatus;
use App\Repository\VehicleRepository;
use App\Tests\Support\DatabaseTestCase;

/**
 * Two requirements whose whole point is what happens *afterwards*: a URL that
 * keeps working once it has been published, and a session that ends when the
 * reader says so.
 */
final class SlugAndSessionTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importSeeds();
    }

    /** `vehicle-catalog` / *Renaming after publication*. */
    public function testRenamingLeavesThePreviousSlugAnsweringPermanently(): void
    {
        $this->logIn($this->makeUser('mod@example.test', 'A Moderator', roles: [AppUser::ROLE_MODERATOR]));

        $form = $this->renameForm('ktm', 'freeride-e-2027');
        $form['slug'] = 'freeride-e-2027-mk2';
        $this->client->submit($form);

        self::assertResponseRedirects('/vehicles/ktm/freeride-e-2027-mk2');
        $this->em->clear();

        $this->client->request('GET', '/vehicles/ktm/freeride-e-2027-mk2');
        self::assertResponseIsSuccessful();

        // The promise: the old address keeps working, permanently.
        $this->client->request('GET', '/vehicles/ktm/freeride-e-2027');
        self::assertResponseRedirects('/vehicles/ktm/freeride-e-2027-mk2', 301);
    }

    /** And the other half: a freed slug is never handed to something else. */
    public function testAFreedSlugIsNeverReassigned(): void
    {
        $this->logIn($this->makeUser('mod2@example.test', 'Moderator Two', roles: [AppUser::ROLE_MODERATOR]));

        $form = $this->renameForm('ktm', 'freeride-e-2027');
        $form['slug'] = 'freeride-e-2027-mk2';
        $this->client->submit($form);
        $this->em->clear();

        // Try to take the slug the rename let go of.
        $form = $this->renameForm('ktm', 'freeride-e-2027-mk2');
        $form['slug'] = 'freeride-e-2027';
        $this->client->submit($form);

        self::assertResponseRedirects('/vehicles/ktm/freeride-e-2027-mk2', 302);
        $this->em->clear();

        // Still where the rename left it, and the old address still redirects
        // there rather than resolving to something new.
        self::assertNotNull($this->vehicles()->findByPath('ktm', 'freeride-e-2027-mk2'));
        self::assertNull($this->vehicles()->findByPath('ktm', 'freeride-e-2027'));
    }

    /** A rename is a moderator action, not something an editor trips over. */
    public function testAnEditorCannotRename(): void
    {
        $this->logIn($this->makeUser('editor@example.test', 'An Editor'));

        // No form is rendered for them at all — the page an editor sees has no
        // rename panel — so this is the direct POST the requirement is about.
        $crawler = $this->client->request('GET', '/vehicles/ktm/freeride-e-2027');
        self::assertCount(0, $crawler->filter('form[action$="/rename"]'), 'an editor is not offered it');

        $this->client->request('POST', '/vehicles/ktm/freeride-e-2027/rename', [
            '_token' => 'whatever',
            'slug' => 'something-else',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    /** `wiki-editing` / *Removing a bogus entry*: 410, and the record survives. */
    public function testARemovedVehicleAnswers410AndKeepsItsHistory(): void
    {
        $vehicle = $this->vehicles()->findByPath('ktm', 'freeride-e-2027');
        self::assertNotNull($vehicle);
        $revisionsBefore = $vehicle->getCurrentRevision()?->getId();

        $vehicle->setStatus(VehicleStatus::Removed);
        $this->em->flush();
        $this->em->clear();

        $this->client->request('GET', '/vehicles/ktm/freeride-e-2027');
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('h1', 'removed');

        // Not deleted: still there, still with its history, still restorable.
        $still = $this->vehicles()->findByPath('ktm', 'freeride-e-2027');
        self::assertNotNull($still);
        self::assertSame($revisionsBefore, $still->getCurrentRevision()?->getId());
        self::assertGreaterThan(0, $still->getSpecValues()->count());
    }

    /** A removed vehicle is not offered to crawlers either. */
    public function testARemovedVehicleLeavesTheSitemap(): void
    {
        $vehicle = $this->vehicles()->findByPath('ktm', 'freeride-e-2027');
        self::assertNotNull($vehicle);
        $vehicle->setStatus(VehicleStatus::Removed);
        $this->em->flush();
        $this->em->clear();

        $this->client->request('GET', '/vehicles/sitemap.xml');
        $xml = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('freeride-e-2027', $xml);
        self::assertStringContainsString('varg-ex-2025', $xml);
    }

    /** Logging out ends the session and lands the reader on their own index. */
    public function testLoggingOutReturnsToTheIndexInTheReadersLanguage(): void
    {
        $this->logIn($this->makeUser('leaver@example.test', 'Leaver'));

        $this->client->request('GET', '/vehicles/account');
        self::assertResponseIsSuccessful();

        $this->client->request('POST', '/vehicles/logout', ['_locale' => 'uk']);
        self::assertResponseRedirects('http://localhost/uk/vehicles');

        // And the session is genuinely gone.
        $this->client->request('GET', '/vehicles/account');
        self::assertResponseRedirects('/vehicles/login');
    }

    private function logIn(AppUser $user): void
    {
        $crawler = $this->client->request('GET', '/vehicles/login');
        $form = $crawler->selectButton('Log in')->form();
        $form['email'] = $user->getEmail();
        $form['password'] = 'correct horse battery';
        $this->client->submit($form);
    }

    /**
     * The rename form, as a moderator meets it.
     *
     * Fetched from the page rather than minted from the container: a CSRF
     * token for a session-backed id needs a request to belong to, and asking
     * the container for one outside a request is asking for a token no browser
     * would ever send.
     */
    private function renameForm(string $make, string $slug): \Symfony\Component\DomCrawler\Form
    {
        $crawler = $this->client->request('GET', "/vehicles/{$make}/{$slug}");
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[action$="/rename"]')->form();
    }


    private function vehicles(): VehicleRepository
    {
        return self::getContainer()->get(VehicleRepository::class);
    }
}
