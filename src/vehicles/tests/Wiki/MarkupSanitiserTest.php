<?php

declare(strict_types=1);

namespace App\Tests\Wiki;

use App\Wiki\MarkupSanitiser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `wiki-editing` / *Content editing*: prose is stored in a restricted markup
 * that cannot emit raw HTML, scripts or remote resources.
 */
final class MarkupSanitiserTest extends TestCase
{
    private MarkupSanitiser $markup;

    protected function setUp(): void
    {
        $this->markup = new MarkupSanitiser();
    }

    /** `wiki-editing` / *Markup injection*. */
    #[DataProvider('refusedInput')]
    public function testDangerousInputIsRefusedOnSave(string $submitted): void
    {
        self::assertFalse($this->markup->isSafe($submitted));
        self::assertNotSame([], $this->markup->problems($submitted));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedInput(): iterable
    {
        yield 'a script tag' => ['<script>alert(1)</script>'];
        yield 'any tag at all' => ['<b>bold</b>'];
        yield 'a bare angle bracket' => ['5 < 6'];
        yield 'a remote image' => ['<img src="https://example.test/x.png">'];
        yield 'a javascript link' => ['[click](javascript:alert(1))'];
        yield 'a data URL' => ['[click](data:text/html,<script>alert(1)</script>)'];
        yield 'an HTML entity' => ['&lt;script&gt;'];
        yield 'a numeric entity' => ['&#60;script&#62;'];
    }

    /**
     * Even so, rendering escapes before it formats. If something invalid ever
     * reached storage — an older revision, a hand-edited row — it renders as
     * the text it is.
     */
    public function testRenderingNeverEmitsWhatItWasGiven(): void
    {
        $html = $this->markup->render('<script>alert(1)</script>');

        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testParagraphsAndEmphasis(): void
    {
        $html = $this->markup->render("First **paragraph**.\n\nSecond *one*.");

        self::assertSame(
            "<p>First <strong>paragraph</strong>.</p>\n<p>Second <em>one</em>.</p>",
            $html,
        );
    }

    public function testHeadingsAndLists(): void
    {
        $html = $this->markup->render("## Drivetrain\n\n- One\n- Two");

        self::assertSame("<h3>Drivetrain</h3>\n<ul><li>One</li><li>Two</li></ul>", $html);
    }

    public function testHttpLinksSurviveWithNofollow(): void
    {
        $html = $this->markup->render('See [the manual](https://example.test/manual).');

        self::assertStringContainsString('href="https://example.test/manual"', $html);
        self::assertStringContainsString('rel="nofollow noopener"', $html);
    }

    /**
     * A scheme the markup does not allow degrades to the link text rather than
     * to a link. Belt and braces: `problems()` already refuses to store it.
     */
    public function testAnUnsafeSchemeRendersAsPlainText(): void
    {
        $html = $this->markup->render('[click](javascript:alert(1))');

        self::assertStringNotContainsString('href', $html);
        self::assertStringContainsString('click', $html);
    }

    public function testOrdinaryProseIsStorable(): void
    {
        $prose = "A battery-electric enduro.\n\n## Drivetrain\n\n"
            ."- 19.2 kW peak\n- No gearbox\n\nSee [KTM](https://www.ktm.com) for the sheet.";

        self::assertTrue($this->markup->isSafe($prose));
    }

    public function testPlainTextStripsTheMarkupForAMetaDescription(): void
    {
        $text = $this->markup->toText("## Drivetrain\n\n**19.2 kW** — see [the sheet](https://example.test).");

        self::assertSame('Drivetrain 19.2 kW — see the sheet.', $text);
    }
}
