<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseTestCase;

/** `read-api`, and the SEO half of `site-integration`. */
final class ApiControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importSeeds();
    }

    /** `read-api` / *Fetching a vehicle*. */
    public function testAVehicleResourceCarriesEverythingNeededToReadItsNumbers(): void
    {
        $this->client->request('GET', '/vehicles/api/v1/vehicles/stark/varg-ex-2025');

        self::assertResponseIsSuccessful();

        $body = $this->json();
        $vehicle = $body['vehicle'];

        self::assertSame('VARG EX', $vehicle['name']);
        self::assertNotNull($vehicle['revision'], 'the current revision id, so a client can tell staleness');

        $values = [];
        foreach ($vehicle['values'] as $value) {
            $values[$value['attribute'].'/'.($value['variant'] ?? '-')] = $value;
        }

        $torque = $values['torque/-'];
        self::assertEqualsWithDelta(1035.845, $torque['canonical'], 0.001);
        self::assertSame('N·m', $torque['canonical_unit']);
        self::assertSame('764 ft-lbs', $torque['original']['value'], 'and what the source printed');
        self::assertSame('lbf·ft', $torque['original']['unit']);
        self::assertSame('torque_at_rear_wheel', $torque['convention'], 'and where it was measured');
        self::assertFalse($torque['unknown']);
        self::assertNotNull($torque['source']);

        $capacity = $values['battery_capacity_charge/-'];
        self::assertTrue($capacity['unknown']);
        self::assertNull($capacity['canonical'], 'unknown carries no number, not a zero');

        self::assertNotEmpty($vehicle['sources']);
        self::assertSame('https://starkfuture.com/products/stark-varg-ex', $vehicle['sources'][0]['url']);
    }

    /** `read-api` / *Attempting a write*. */
    public function testEveryWriteMethodIsRefusedWithMethodNotAllowed(): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->client->request($method, '/vehicles/api/v1/vehicles/stark/varg-ex-2025');

            self::assertResponseStatusCodeSame(405, $method.' should be refused');
            self::assertResponseHeaderSame('Allow', 'GET, HEAD, OPTIONS');
            self::assertSame('read_only', $this->json()['error']);
        }
    }

    public function testTheListIsFilterableAndCounted(): void
    {
        $this->client->request('GET', '/vehicles/api/v1/vehicles?propulsion=electric');

        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->json()['total']);

        $this->client->request('GET', '/vehicles/api/v1/vehicles?propulsion=combustion');
        self::assertSame(0, $this->json()['total']);
    }

    /** The registry, so a client can interpret any value it is handed. */
    public function testTheAttributeRegistryIsPublished(): void
    {
        $this->client->request('GET', '/vehicles/api/v1/attributes');

        self::assertResponseIsSuccessful();

        $attributes = [];
        foreach ($this->json()['attributes'] as $attribute) {
            $attributes[$attribute['slug']] = $attribute;
        }

        self::assertSame('rake_from_vertical', $attributes['rake']['convention']);
        self::assertSame('°', $attributes['rake']['canonical_unit']);
        self::assertSame('Rake', $attributes['rake']['label']['en']);
        self::assertNotNull($attributes['rake']['label']['uk'], 'both languages at once, rather than by URL');
    }

    /** `read-pages` / *Repeat anonymous request*, at the API. */
    public function testAnUnchangedResourceAnswers304(): void
    {
        $this->client->request('GET', '/vehicles/api/v1/vehicles/ktm/freeride-e-2027');
        $etag = $this->client->getResponse()->getEtag();
        self::assertNotNull($etag);

        $this->client->request(
            'GET',
            '/vehicles/api/v1/vehicles/ktm/freeride-e-2027',
            server: ['HTTP_IF_NONE_MATCH' => $etag],
        );

        self::assertResponseStatusCodeSame(304);
    }

    public function testTheApiIsNotDuplicatedUnderTheUkrainianPrefix(): void
    {
        // One API URL. A machine reading `torque` wants the attribute's slug,
        // not a label, so there is nothing for a second prefix to change.
        $this->client->request('GET', '/uk/vehicles/api/v1/vehicles');

        self::assertResponseStatusCodeSame(404);
    }

    /** `site-integration` / *Crawler reaches an edit URL*. */
    public function testTheSitemapListsPublishedVehiclesInBothLocalesAndNothingElse(): void
    {
        $this->client->request('GET', '/vehicles/sitemap.xml');

        self::assertResponseIsSuccessful();

        $xml = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('/vehicles/ktm/freeride-e-2027</loc>', $xml);
        self::assertStringContainsString('/uk/vehicles/ktm/freeride-e-2027</loc>', $xml);
        self::assertStringContainsString('hreflang="x-default"', $xml);

        foreach (['/edit', '/history', '/login', '/register', '/account', '/compare', '/search'] as $excluded) {
            self::assertStringNotContainsString($excluded, $xml, $excluded.' has no business in a sitemap');
        }
    }

    /** `site-integration` / *Sharing a vehicle*. */
    public function testAVehiclePageOffersACardShowingTheVehicleTheMakeAndTheSite(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/ktm/freeride-e-2027');

        $image = (string) $crawler->filter('meta[property="og:image"]')->attr('content');
        self::assertStringEndsWith('/vehicles/ktm/freeride-e-2027/card.png', $image);
        self::assertSame('1200', $crawler->filter('meta[property="og:image:width"]')->attr('content'));
        self::assertSame('630', $crawler->filter('meta[property="og:image:height"]')->attr('content'));

        $alt = (string) $crawler->filter('meta[property="og:image:alt"]')->attr('content');
        self::assertStringContainsString('KTM', $alt);
        self::assertStringContainsString('Freeride E', $alt);
    }

    public function testTheCardIsAPngAtTheSiteSize(): void
    {
        $this->client->request('GET', '/vehicles/ktm/freeride-e-2027/card.png');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        $size = getimagesizefromstring((string) $this->client->getResponse()->getContent());

        self::assertIsArray($size);
        self::assertSame([1200, 630], [$size[0], $size[1]]);
    }

    /** `i18n` / *Crawler on the Ukrainian page*. */
    public function testEveryPageStatesItsCanonicalAndItsAlternates(): void
    {
        $crawler = $this->client->request('GET', '/uk/vehicles/ktm/freeride-e-2027');

        self::assertStringEndsWith(
            '/uk/vehicles/ktm/freeride-e-2027',
            (string) $crawler->filter('link[rel="canonical"]')->attr('href'),
        );

        $alternates = [];
        foreach ($crawler->filter('link[rel="alternate"]') as $node) {
            \assert($node instanceof \DOMElement);
            $alternates[$node->getAttribute('hreflang')] = $node->getAttribute('href');
        }

        self::assertArrayHasKey('en', $alternates);
        self::assertArrayHasKey('uk', $alternates);
        self::assertArrayHasKey('x-default', $alternates);
        self::assertSame($alternates['en'], $alternates['x-default']);
        self::assertStringEndsWith('/vehicles/ktm/freeride-e-2027', $alternates['en']);
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }
}
