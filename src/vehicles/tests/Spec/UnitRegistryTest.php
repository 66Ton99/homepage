<?php

declare(strict_types=1);

namespace App\Tests\Spec;

use App\Enum\Dimension;
use App\Spec\Exception\UnknownUnitException;
use App\Spec\UnitRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnitRegistryTest extends TestCase
{
    private UnitRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new UnitRegistry();
    }

    /**
     * Lookup folds case, so two symbols that differ only in case would resolve
     * to whichever happened to be registered last. Adding one should fail the
     * suite rather than corrupt a conversion.
     */
    public function testNoTwoUnitsCollideOnceLowercased(): void
    {
        $seen = [];
        foreach ($this->registry->all() as $unit) {
            $key = UnitRegistry::normalise($unit->symbol);
            self::assertArrayNotHasKey($key, $seen, \sprintf(
                '"%s" and "%s" both normalise to "%s".',
                $unit->symbol,
                $seen[$key] ?? '',
                $key,
            ));
            $seen[$key] = $unit->symbol;
        }
    }

    public function testEveryDimensionHasExactlyOneCanonicalUnit(): void
    {
        foreach (Dimension::cases() as $dimension) {
            if (Dimension::Dimensionless === $dimension) {
                continue;
            }

            $canonical = array_filter(
                $this->registry->forDimension($dimension),
                static fn ($u): bool => $u->isCanonical(),
            );

            self::assertCount(1, $canonical, $dimension->value.' needs exactly one canonical unit');
            self::assertSame(1.0, reset($canonical)->factor);
        }
    }

    /** The two seed sheets shout their units and spell the degree sign two ways. */
    #[DataProvider('sourceSpellings')]
    public function testSourceSpellingsResolve(string $printed, string $symbol): void
    {
        self::assertSame($symbol, $this->registry->get($printed)->symbol);
    }

    /** @return iterable<string, array{string, string}> */
    public static function sourceSpellings(): iterable
    {
        yield 'KTM kilograms' => ['KG', 'kg'];
        yield 'KTM millimetres' => ['MM', 'mm'];
        yield 'KTM kilowatts' => ['KW', 'kW'];
        yield 'KTM newton-metres' => ['NM', 'N·m'];
        yield 'KTM amp-hours' => ['AH', 'Ah'];
        yield 'KTM minutes with a full stop' => ['MIN.', 'min'];
        yield 'KTM hertz' => ['HZ', 'Hz'];
        yield 'KTM revolutions' => ['RPM', 'rpm'];
        yield 'KTM degree sign' => ['°', '°'];
        yield 'Stark masculine ordinal for degrees' => ['º', '°'];
        yield 'Stark pounds' => ['lbs', 'lb'];
        yield 'Stark foot-pounds' => ['ft-lbs', 'lbf·ft'];
        yield 'Stark centimetres' => ['cm', 'cm'];
        yield 'Stark horsepower' => ['hp', 'hp'];
    }

    public function testUnknownUnitIsRefused(): void
    {
        $this->expectException(UnknownUnitException::class);
        $this->registry->get('smoots');
    }
}
