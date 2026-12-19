<?php

declare(strict_types=1);

namespace App\Tests\Spec;

use App\Enum\UnitSystem;
use App\Spec\Exception\UnitMismatchException;
use App\Spec\UnitConverter;
use App\Spec\UnitRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitConverterTest extends TestCase
{
    private UnitConverter $converter;

    protected function setUp(): void
    {
        $this->converter = new UnitConverter(new UnitRegistry());
    }

    /**
     * The numbers the two seed sheets actually print, converted to the unit
     * their attribute stores.
     */
    #[DataProvider('seedConversions')]
    public function testSeedValuesReachCanonical(float $value, string $unit, float $expected, float $delta): void
    {
        self::assertEqualsWithDelta($expected, $this->converter->toCanonical($value, $unit), $delta);
    }

    /** @return iterable<string, array{float, string, float, float}> */
    public static function seedConversions(): iterable
    {
        // spec-model / Canonical and original values: "264 lbs" is 119.7 kg.
        yield 'Stark weight' => [264.0, 'lbs', 119.748, 0.001];
        yield 'KTM weight' => [112.0, 'KG', 112.0, 0.0];
        yield 'KTM seat height' => [910.0, 'MM', 0.91, 0.0];
        yield 'Stark seat height' => [99.0, 'cm', 0.99, 0.0];
        yield 'KTM max power' => [19.2, 'KW', 19200.0, 0.0];
        yield 'KTM rated output' => [8.3, 'KW', 8300.0, 0.0];
        // Stark's 80 hp variant, in mechanical horsepower.
        yield 'Stark power' => [80.0, 'hp', 59655.99, 0.01];
        // 764 lbf·ft is about 1036 N·m — the number the proposal quotes.
        yield 'Stark torque' => [764.0, 'ft-lbs', 1035.845, 0.001];
        yield 'KTM torque' => [37.6, 'NM', 37.6, 0.0];
        yield 'KTM battery charge' => [110.0, 'AH', 396000.0, 0.0];
        yield 'KTM charging time' => [480.0, 'MIN.', 28800.0, 0.0];
        yield 'Stark charging time' => [3.5, 'h', 12600.0, 0.0];
    }

    public function testRoundTripThroughAnotherSystemIsLossless(): void
    {
        $canonical = $this->converter->toCanonical(264.0, 'lbs');

        self::assertEqualsWithDelta(264.0, $this->converter->fromCanonical($canonical, 'lb'), 1e-9);
    }

    /**
     * The imperial switch recomputes from the canonical value rather than from
     * whatever the source used, so no display path chains conversions.
     */
    public function testDisplayConversionRunsFromCanonical(): void
    {
        $canonicalMetres = $this->converter->toCanonical(910.0, 'MM');

        self::assertEqualsWithDelta(35.8267, $this->converter->fromCanonical($canonicalMetres, 'in'), 0.0001);
    }

    public function testCrossingDimensionsIsRefused(): void
    {
        $this->expectException(UnitMismatchException::class);
        $this->converter->convert(1.0, 'kg', 'mm');
    }

    public function testDisplayUnitPrefersTheAttributeSpelling(): void
    {
        self::assertSame('mm', $this->converter->displayUnit('m', UnitSystem::Metric, 'mm', 'in'));
        self::assertSame('in', $this->converter->displayUnit('m', UnitSystem::Imperial, 'mm', 'in'));
        // No preference declared: the canonical unit is what gets shown.
        self::assertSame('m', $this->converter->displayUnit('m', UnitSystem::Imperial));
    }
}
