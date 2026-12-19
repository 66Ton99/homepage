<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Import\FixtureImporter;
use App\Tests\Support\DatabaseTestCase;

/**
 * The comparison page as a reader meets it: two vehicles named in the URL, a
 * unit switch that stays linkable, and a table that refuses to draw a
 * conclusion it has no basis for.
 */
final class CompareControllerTest extends DatabaseTestCase
{
    private const string PAIR = '/vehicles/compare?a=ktm/freeride-e-2027&b=stark/varg-ex-2025';

    protected function setUp(): void
    {
        parent::setUp();

        $this->importSeeds();
    }

    /** The `?a=…&b=…` form the URL map documents. */
    public function testTwoVehiclesNamedInTheUrlAreCompared(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        self::assertResponseIsSuccessful();

        $headers = $crawler->filter('thead th')->each(static fn ($th): string => trim($th->text()));
        self::assertContains('KTM Freeride E', $headers);
        self::assertContains('Stark Future VARG EX', $headers);
    }

    /**
     * A no-JS form submits checkboxes, which is `v[]`, not `a`/`b`. Both reach
     * the same page.
     */
    public function testTheFormsRepeatedParameterWorksToo(): void
    {
        $crawler = $this->client->request(
            'GET',
            '/vehicles/compare?v%5B%5D=ktm/freeride-e-2027&v%5B%5D=stark/varg-ex-2025',
        );

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('table.compare-table')->count());
    }

    /** Fewer than two is the picker, not an empty table. */
    public function testOneVehicleOffersThePicker(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/compare?a=ktm/freeride-e-2027');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('table.compare-table'));
        self::assertGreaterThan(0, $crawler->filter('.pick-list input[type="checkbox"]')->count());
    }

    /** A path that names nothing is said so, not silently dropped. */
    public function testAnUnknownVehicleIsReportedRatherThanIgnored(): void
    {
        $crawler = $this->client->request(
            'GET',
            '/vehicles/compare?a=ktm/freeride-e-2027&b=ktm/does-not-exist',
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.fallback-note', 'ktm/does-not-exist');
    }

    /**
     * `spec-model` / *Torque at different points*: the two measuring points get
     * a row each, both annotated, and no cell is marked as the row's end —
     * there is no "more torque" verdict to draw.
     */
    public function testTorqueRowsAreAnnotatedAndCarryNoVerdict(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        $torqueRows = $crawler->filter('tbody tr')->reduce(
            static fn ($row): bool => str_starts_with(trim($row->filter('th')->text()), 'Torque'),
        );

        self::assertCount(2, $torqueRows);

        $torqueRows->each(static function ($row): void {
            self::assertStringContainsString('motor shaft', $row->text());
            self::assertStringContainsString('rear wheel', $row->text());
            self::assertCount(0, $row->filter('.extreme'), 'nothing here says which bike wins');
        });
    }

    /** `spec-model` / *Rake versus steering head angle*, on the page itself. */
    public function testRakeIsOneRowAndTheRawFiguresAreNeverSetAgainstEachOther(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        $rakeRows = $crawler->filter('tbody tr')->reduce(
            static fn ($row): bool => str_starts_with(trim($row->filter('th')->text()), 'Rake'),
        );

        self::assertCount(1, $rakeRows);

        $text = $rakeRows->text();
        self::assertStringContainsString('24.4', $text, "KTM's figure, on Stark's baseline");
        self::assertStringContainsString('26.1', $text);
        self::assertStringNotContainsString('65.6', $text, 'the raw figure belongs on the vehicle page, not here');
    }

    /** `read-pages` / *Comparing across sources*: the unit is stated once. */
    public function testTheUnitAppearsInTheRowHeaderAndNotInTheCells(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        $weight = $crawler->filter('tbody tr')->reduce(
            static fn ($row): bool => str_starts_with(trim($row->filter('th')->text()), 'Dry weight'),
        )->first();

        self::assertStringContainsString('kg', $weight->filter('th .unit')->text());
        self::assertCount(0, $weight->filter('td .unit:not(.value)')->reduce(
            static fn ($node): bool => 'kg' === trim($node->text()),
        ));
        self::assertStringContainsString('converted', $weight->text(), '264 lbs became 119.7 kg by arithmetic');
    }

    /** The unit switch keeps both vehicles and stays a link. */
    public function testTheImperialSwitchKeepsTheSelection(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        $link = $crawler->filter('.toolbar a')->reduce(
            static fn ($a): bool => 'Imperial' === trim($a->text()),
        )->first();

        $href = urldecode((string) $link->attr('href'));
        self::assertStringContainsString('a=ktm/freeride-e-2027', $href);
        self::assertStringContainsString('b=stark/varg-ex-2025', $href);
        self::assertStringContainsString('units=imperial', $href);

        $this->client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table.compare-table', 'lb');
    }

    public function testUkrainianComparisonRendersInUkrainian(): void
    {
        $crawler = $this->client->request('GET', '/uk'.self::PAIR);

        self::assertResponseIsSuccessful();
        self::assertSame('uk', $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString('Крутний момент', $crawler->filter('tbody')->text());
    }

    /** A comparison is a query. Useful to link, not to index. */
    public function testComparisonsAreNotOfferedToCrawlers(): void
    {
        $crawler = $this->client->request('GET', self::PAIR);

        self::assertStringContainsString('noindex', (string) $crawler->filter('meta[name="robots"]')->attr('content'));
    }
}
