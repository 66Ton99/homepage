<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Import\FixtureImporter;
use App\Tests\Support\DatabaseTestCase;

/**
 * `read-pages` / *Search* and `vehicle-catalog` / *Filtering*.
 *
 * The point of both is the same: a result is a URL. Nothing is remembered in a
 * session, so the page a reader is looking at is the page they can send.
 */
final class SearchControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->importSeeds();
    }

    /** `read-pages` / *Free-text search*. */
    public function testFreeTextFindsAModelAndListsItsMakeAndYear(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?q=VARG');

        self::assertResponseIsSuccessful();

        $row = $crawler->filter('tbody tr');
        self::assertCount(1, $row);
        self::assertStringContainsString('VARG EX', $row->text());
        self::assertStringContainsString('Stark Future', $row->text(), 'the make is listed');
        self::assertStringContainsString('2025', $row->text(), 'and the model year');
    }

    public function testTheQueryStaysInTheUrl(): void
    {
        $this->client->request('GET', '/vehicles/search?q=Freeride');

        self::assertSame(
            '/vehicles/search?q=Freeride',
            $this->client->getRequest()->getRequestUri(),
            'the result is addressable, not a POST somebody cannot link',
        );
        self::assertSelectorTextContains('tbody tr', 'Freeride E');
    }

    public function testSearchingByMakeName(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?q=KTM');

        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody tr', 'Freeride E');
    }

    public function testSearchingByModelYear(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?year=2027');

        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody tr', 'Freeride E');
    }

    public function testFilteringByMake(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?make=stark');

        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody tr', 'VARG EX');
    }

    public function testCombiningFiltersNarrowsRatherThanWidens(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?make=stark&year=2027');

        self::assertCount(0, $crawler->filter('tbody tr'), 'Stark has no 2027 model year');
        self::assertSelectorTextContains('.panel-body', 'Nothing matches');
    }

    /**
     * A year that is not a year filters nothing, rather than matching nothing.
     * An empty page reads as "this wiki has no bikes", which would be a lie.
     */
    public function testANonsenseYearIsIgnoredRatherThanMatchedAgainstNothing(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?q=VARG&year=enduro');

        self::assertCount(1, $crawler->filter('tbody tr'));
    }

    /** An unsearched page is the form, not an empty result set. */
    public function testTheBarePageOffersTheFormWithoutClaimingNothingMatched(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[role="search"]'));
        self::assertSelectorNotExists('tbody tr');
        self::assertSelectorTextNotContains('body', 'Nothing matches');
    }

    /** `vehicle-catalog` / *Filtering*: the index filters, and says so in the URL. */
    public function testIndexFiltersByPropulsionAndKeepsItLinkable(): void
    {
        $crawler = $this->client->request('GET', '/vehicles?propulsion=combustion');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.cards .card'), 'both seeds are electric');
        self::assertSame('/vehicles?propulsion=combustion', $this->client->getRequest()->getRequestUri());

        $electric = $this->client->request('GET', '/vehicles?propulsion=electric');
        self::assertCount(2, $electric->filter('.cards .card'));
    }

    /** Both locales, same results, each at its own address. */
    public function testUkrainianSearchWorksAtItsOwnUrl(): void
    {
        $crawler = $this->client->request('GET', '/uk/vehicles/search?q=VARG');

        self::assertResponseIsSuccessful();
        self::assertSame('uk', $crawler->filter('html')->attr('lang'));
        self::assertCount(1, $crawler->filter('tbody tr'));
    }

    /** Query pages are addressable but not worth indexing. */
    public function testResultPagesAreNotOfferedToCrawlers(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/search?q=VARG');

        self::assertStringContainsString('noindex', (string) $crawler->filter('meta[name="robots"]')->attr('content'));
    }
}
