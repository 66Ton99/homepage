<?php

declare(strict_types=1);

namespace App\Tests\Spec;

use App\Enum\DataType;
use App\Spec\Exception\ValueParseException;
use App\Spec\UnitRegistry;
use App\Spec\ValueParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValueParserTest extends TestCase
{
    private ValueParser $parser;

    protected function setUp(): void
    {
        $this->parser = new ValueParser(new UnitRegistry());
    }

    /**
     * seed-edge-cases 2. `50,4 V`, `19,2 KW` and `8,3 KW` sit on the same KTM
     * page as `37.6 NM` and `65.6 °`. Both separators parse; neither original
     * string is rewritten.
     */
    #[DataProvider('mixedSeparators')]
    public function testBothDecimalSeparatorsParse(string $printed, float $number, ?string $unit): void
    {
        $parsed = $this->parser->parse($printed, DataType::Decimal);

        self::assertSame($number, $parsed->number);
        self::assertSame($unit, $parsed->unit);
        self::assertSame($printed, $parsed->original, 'the source string is kept verbatim');
    }

    /** @return iterable<string, array{string, float, string|null}> */
    public static function mixedSeparators(): iterable
    {
        yield 'comma decimal' => ['50,4 V', 50.4, 'V'];
        yield 'comma decimal, shouted unit' => ['19,2 KW', 19.2, 'kW'];
        yield 'point decimal' => ['37.6 NM', 37.6, 'N·m'];
        yield 'point decimal, degree sign' => ['65.6 °', 65.6, '°'];
        yield 'masculine ordinal' => ['26.1 º', 26.1, '°'];
        yield 'imperial' => ['264 lbs', 264.0, 'lb'];
        yield 'no unit' => ['90', 90.0, null];
    }

    public function testThousandsGroupingIsNotReadAsADecimal(): void
    {
        self::assertSame(1234.0, $this->parser->parse('1,234', DataType::Decimal)->number);
        self::assertSame(1234.5, $this->parser->parse('1,234.5', DataType::Decimal)->number);
        self::assertSame(1234.5, $this->parser->parse('1.234,5', DataType::Decimal)->number);
        self::assertSame(12000.0, $this->parser->parse('12000 RPM', DataType::Integer)->number);
    }

    /**
     * seed-edge-cases 1. `FEHLENDE VARIABLE` is KTM's own template variable,
     * printed in German on a customer-facing sheet. It is never a value.
     */
    public function testPrintedPlaceholderBecomesUnknown(): void
    {
        $parsed = $this->parser->parse('FEHLENDE VARIABLE', DataType::Decimal);

        self::assertTrue($parsed->isUnknown);
        self::assertNull($parsed->number);
        self::assertSame('FEHLENDE VARIABLE', $parsed->note, 'the placeholder survives only as a note');
    }

    #[DataProvider('unknownMarkers')]
    public function testUnknownMarkers(string $printed): void
    {
        self::assertTrue($this->parser->parse($printed, DataType::Decimal)->isUnknown);
    }

    /** @return iterable<string, array{string}> */
    public static function unknownMarkers(): iterable
    {
        yield 'empty' => [''];
        yield 'dash' => ['-'];
        yield 'em dash' => ['—'];
        yield 'n/a' => ['N/A'];
        yield 'question mark' => ['?'];
        yield 'not published' => ['not published'];
        yield 'German placeholder' => ['fehlende variable'];
    }

    /**
     * seed-edge-cases 7. `90 - 265 V` is a value with two ends, not a string.
     */
    public function testRangeParsesIntoMinimumAndMaximum(): void
    {
        $parsed = $this->parser->parse('90 - 265 V', DataType::Range);

        self::assertSame(DataType::Range, $parsed->dataType);
        self::assertSame(90.0, $parsed->min);
        self::assertSame(265.0, $parsed->max);
        self::assertSame('V', $parsed->unit);
    }

    public function testFrequencyRangeParses(): void
    {
        $parsed = $this->parser->parse('50 - 60 HZ', DataType::Range);

        self::assertSame(50.0, $parsed->min);
        self::assertSame(60.0, $parsed->max);
        self::assertSame('Hz', $parsed->unit);
    }

    public function testRangeRejectsAnInvertedPair(): void
    {
        $this->expectException(ValueParseException::class);
        $this->parser->parse('265 - 90 V', DataType::Range);
    }

    /**
     * seed-edge-cases 6. One printed row holding two quantities is split by
     * the fixture into one value per attribute — the parser never guesses at
     * it, so a compound reaching it is an error rather than half a value.
     */
    public function testCompoundRowIsRefusedRatherThanGuessed(): void
    {
        $this->expectException(ValueParseException::class);
        $this->parser->parse('90 - 265 V / 50 - 60 HZ', DataType::Range);
    }

    /** seed-edge-cases 8. `13:50` is a ratio; as a string it sorts by nothing. */
    public function testRatioParses(): void
    {
        $parsed = $this->parser->parse('13:50', DataType::Ratio);

        self::assertSame(13, $parsed->numerator);
        self::assertSame(50, $parsed->denominator);
        self::assertSame(0.26, $parsed->number, 'a comparable number comes along for sorting');
    }

    public function testRatioRejectsAZeroDenominator(): void
    {
        $this->expectException(ValueParseException::class);
        $this->parser->parse('13:0', DataType::Ratio);
    }

    /**
     * seed-edge-cases 13. Composite strings stay text in v1 — but they stay
     * text deliberately, declared by the registry, not by the parser giving up.
     */
    public function testCompositeStringsStayText(): void
    {
        $parsed = $this->parser->parse('PRO TAPER, ALUMINUM Ø 28/22 MM', DataType::Text);

        self::assertSame('PRO TAPER, ALUMINUM Ø 28/22 MM', $parsed->text);
        self::assertFalse($parsed->isUnknown);
    }

    /**
     * import-provenance: a fixture value that does not match its attribute's
     * data type fails loudly and names the row.
     */
    public function testTypeMismatchNamesTheRow(): void
    {
        try {
            $this->parser->parse('CHROME-MOLYBDENUM STEEL FRAME', DataType::Decimal, 'ktm/freeride-e-2027 → frame_design');
            self::fail('expected a ValueParseException');
        } catch (ValueParseException $e) {
            self::assertStringContainsString('ktm/freeride-e-2027 → frame_design', $e->getMessage());
            self::assertStringContainsString('CHROME-MOLYBDENUM STEEL FRAME', $e->getMessage());
        }
    }

    public function testUnitOutsideTheRegistryIsRefused(): void
    {
        $this->expectException(ValueParseException::class);
        $this->parser->parse('12 smoots', DataType::Decimal);
    }

    public function testIntegerRejectsAFraction(): void
    {
        $this->expectException(ValueParseException::class);
        $this->parser->parse('12000.5 RPM', DataType::Integer);
    }
}
