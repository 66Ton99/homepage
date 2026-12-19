<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The launch checklist, as tests.
 *
 * These are phase 8's questions asked of the running application rather than
 * of a person with a browser: both seeds in both languages, every page usable
 * with no JavaScript at all, and the semantics an assistive technology needs.
 *
 * The no-JS half needs no special arrangement — BrowserKit runs no scripts, so
 * *every* functional test in this suite is already a no-JS pass. What is here
 * is the part that would otherwise go unstated: that the pages a reader has to
 * be able to use without scripts are reachable and complete without them.
 */
final class LaunchTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importSeeds();
    }

    /** 8.1 — both seed vehicles render correctly in both locales. */
    #[DataProvider('seedPages')]
    public function testSeedVehiclesRenderInBothLocales(string $path, string $locale, string $expect): void
    {
        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSame($locale, $crawler->filter('html')->attr('lang'));
        self::assertSelectorTextContains('h1', $expect);

        // Not an empty shell: the specification tables are on the page.
        self::assertGreaterThanOrEqual(4, $crawler->filter('article.panel table')->count());
        self::assertGreaterThan(20, $crawler->filter('tbody tr')->count());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function seedPages(): iterable
    {
        yield 'KTM in English' => ['/vehicles/ktm/freeride-e-2027', 'en', 'Freeride E'];
        yield 'KTM in Ukrainian' => ['/uk/vehicles/ktm/freeride-e-2027', 'uk', 'Freeride E'];
        yield 'Stark in English' => ['/vehicles/stark/varg-ex-2025', 'en', 'VARG EX'];
        yield 'Stark in Ukrainian' => ['/uk/vehicles/stark/varg-ex-2025', 'uk', 'VARG EX'];
    }

    /** The Ukrainian page is actually Ukrainian, not English with a prefix. */
    public function testUkrainianPagesUseTheUkrainianRegistryLabels(): void
    {
        $crawler = $this->client->request('GET', '/uk/vehicles/ktm/freeride-e-2027');
        $text = implode(' ', $crawler->filter('tbody')->each(static fn (Crawler $n): string => $n->text()));

        self::assertStringContainsString('Крутний момент', $text);
        self::assertStringContainsString('Колісна база', $text);
        self::assertStringContainsString('Суха вага', $text);
    }

    /** `i18n` / *Language switch*: the same vehicle, not the index. */
    public function testTheLanguageSwitchLandsOnTheSameVehicle(): void
    {
        $crawler = $this->client->request('GET', '/vehicles/stark/varg-ex-2025');
        $link = $crawler->filter('.langswitch a')->first();

        self::assertSame('/uk/vehicles/stark/varg-ex-2025', $link->attr('href'));

        $this->client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'VARG EX');
    }

    /**
     * 8.2 — reading, searching, comparing, logging in and editing all work
     * with no JavaScript. Every request below runs without a script engine.
     */
    #[DataProvider('noScriptJourneys')]
    public function testEveryJourneyWorksWithoutJavaScript(string $path, string $selector): void
    {
        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter($selector)->count(), $path.' needs '.$selector);
    }

    /** @return iterable<string, array{string, string}> */
    public static function noScriptJourneys(): iterable
    {
        yield 'reading the index' => ['/vehicles', '.cards .card'];
        yield 'reading a vehicle' => ['/vehicles/ktm/freeride-e-2027', 'tbody tr'];
        yield 'searching' => ['/vehicles/search?q=VARG', 'tbody tr'];
        yield 'comparing' => ['/vehicles/compare?a=ktm/freeride-e-2027&b=stark/varg-ex-2025', 'table.compare-table'];
        yield 'logging in' => ['/vehicles/login', 'form input[type="password"]'];
        yield 'registering' => ['/vehicles/register', 'form input[type="email"]'];
        yield 'history' => ['/vehicles/ktm/freeride-e-2027/history', 'tbody tr'];
    }

    /**
     * The edit form is complete without scripts: every row that exists is
     * editable and the form saves. Only *adding* a row needs JavaScript, and
     * the button that does it is hidden until a script un-hides it, so nobody
     * is offered a control that does nothing.
     */
    public function testTheEditFormIsUsableWithoutScripts(): void
    {
        $this->makeUser('editor@example.test', 'An Editor');

        $crawler = $this->client->request('GET', '/vehicles/login');
        $form = $crawler->selectButton('Log in')->form();
        $form['email'] = 'editor@example.test';
        $form['password'] = 'correct horse battery';
        $this->client->submit($form);

        $crawler = $this->client->request('GET', '/vehicles/ktm/freeride-e-2027/edit');
        self::assertResponseIsSuccessful();

        self::assertGreaterThan(20, $crawler->filter('[data-spec-row]')->count(), 'every existing row is editable');
        self::assertGreaterThan(0, $crawler->filter('[data-collection-add][hidden]')->count(), 'and the add button waits for a script');
        self::assertGreaterThan(0, $crawler->filter('button[type="submit"]')->count());
    }

    /** 8.3 — the semantics an assistive technology needs. */
    #[DataProvider('accessiblePages')]
    public function testPagesCarryTheSemanticsTheyClaim(string $path): void
    {
        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'), 'exactly one first-level heading');
        self::assertNotSame('', (string) $crawler->filter('html')->attr('lang'));
        self::assertGreaterThan(0, $crawler->filter('main')->count());
        self::assertGreaterThan(0, $crawler->filter('nav[aria-label]')->count(), 'every nav says what it is');

        // A table without header cells is a grid of numbers nobody can read
        // out of order.
        foreach ($crawler->filter('table') as $table) {
            $rows = new Crawler($table);
            self::assertGreaterThan(0, $rows->filter('th')->count(), $path.' has a table with no header cells');
        }

        // Every control a reader can operate has a name.
        foreach ($crawler->filter('input:not([type="hidden"]), select, textarea') as $control) {
            \assert($control instanceof \DOMElement);
            $id = $control->getAttribute('id');
            $named = '' !== $control->getAttribute('aria-label')
                || ('' !== $id && $crawler->filter('label[for="'.$id.'"]')->count() > 0);

            self::assertTrue($named, $path.': control "'.($id ?: $control->getAttribute('name')).'" has no label');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function accessiblePages(): iterable
    {
        yield 'index' => ['/vehicles'];
        yield 'vehicle' => ['/vehicles/ktm/freeride-e-2027'];
        yield 'comparison' => ['/vehicles/compare?a=ktm/freeride-e-2027&b=stark/varg-ex-2025'];
        yield 'search' => ['/vehicles/search?q=VARG'];
        yield 'login' => ['/vehicles/login'];
        yield 'Ukrainian vehicle' => ['/uk/vehicles/stark/varg-ex-2025'];
    }

    /**
     * 8.3, the measurable half. Every colour the stylesheet uses for text is
     * checked against WCAG AA rather than eyeballed — this is the test that
     * catches somebody copying a token back from the static site's palette,
     * where a 3.95:1 caption colour is affordable and here is not.
     */
    #[DataProvider('textColours')]
    public function testTextColoursMeetWcagAa(string $token, string $foreground, string $background): void
    {
        self::assertGreaterThanOrEqual(
            4.5,
            self::contrast($foreground, $background),
            \sprintf('%s (%s on %s) is below WCAG AA', $token, $foreground, $background),
        );
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function textColours(): iterable
    {
        // The panel background is the --panel token over --bg; at 0.92 alpha
        // it resolves to very nearly #111313, which is what is checked.
        foreach (['background' => '#0d0e0e', 'panel' => '#111313'] as $where => $background) {
            yield '--text on the '.$where => ['--text', '#dcd9d4', $background];
            yield '--muted on the '.$where => ['--muted', '#a69e92', $background];
            yield '--faint on the '.$where => ['--faint', '#837c70', $background];
            yield '--accent on the '.$where => ['--accent', '#ebe4d2', $background];
            yield '--accent-soft on the '.$where => ['--accent-soft', '#c5c0b1', $background];
            yield '--good on the '.$where => ['--good', '#b9ca9c', $background];
            yield '--warn on the '.$where => ['--warn', '#d7b47a', $background];
            yield '--danger on the '.$where => ['--danger', '#df9b87', $background];
        }
    }

    /** The stylesheet is the source of truth, so it has to hold what is tested. */
    public function testTheStylesheetUsesTheColoursThatWereChecked(): void
    {
        $css = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/styles/app.css');

        foreach (['#dcd9d4', '#a69e92', '#837c70', '#ebe4d2', '#c5c0b1', '#b9ca9c', '#d7b47a', '#df9b87'] as $colour) {
            self::assertStringContainsString($colour, $css);
        }

        self::assertStringNotContainsString(
            '--faint: #777064',
            $css,
            "the static site's faint colour does not meet AA at this text size",
        );
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            /** @var array{int, int, int} $rgb */
            $rgb = sscanf($hex, '#%02x%02x%02x');
            $channel = static function (int $c): float {
                $c /= 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            };

            return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
        };

        $first = $luminance($a);
        $second = $luminance($b);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }
}
