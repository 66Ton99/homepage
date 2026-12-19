<?php

declare(strict_types=1);

namespace App\Tests\Spec;

use App\Enum\DataType;
use App\Spec\AttributeRegistryDefinition;
use App\Spec\UnitRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The registry is the contract that makes two bikes entered five months apart
 * comparable. These are the ways it can be wrong without anybody noticing
 * until a page renders.
 */
final class AttributeRegistryDefinitionTest extends TestCase
{
    private UnitRegistry $units;

    protected function setUp(): void
    {
        $this->units = new UnitRegistry();
    }

    public function testEveryGroupIsDefinedAndOrdered(): void
    {
        $groups = AttributeRegistryDefinition::groups();

        self::assertSame(array_keys($groups), array_keys(AttributeRegistryDefinition::attributes()));
        self::assertSame(array_values($groups), array_unique(array_values($groups)));
    }

    public function testSlugsAreUniqueAcrossGroups(): void
    {
        $slugs = array_map(
            static fn (array $row): string => $row['definition']['slug'],
            AttributeRegistryDefinition::flattened(),
        );

        self::assertSame(\count($slugs), \count(array_unique($slugs)), 'two attributes share a slug');
    }

    /** Every unit named by the registry has to exist, or its values are unreadable. */
    public function testEveryNamedUnitResolves(): void
    {
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            foreach (['unit', 'metric', 'imperial'] as $key) {
                if (isset($d[$key])) {
                    self::assertTrue(
                        $this->units->has($d[$key]),
                        \sprintf('%s names "%s" as its %s unit', $d['slug'], $d[$key], $key),
                    );
                }
            }
        }
    }

    /**
     * The canonical unit stores the value; a display unit only re-expresses
     * it. Naming a display unit of a different dimension would silently
     * produce a number in the wrong quantity.
     */
    public function testDisplayUnitsShareTheCanonicalDimension(): void
    {
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            if (!isset($d['unit'])) {
                continue;
            }

            $canonical = $this->units->get($d['unit']);
            foreach (['metric', 'imperial'] as $key) {
                if (isset($d[$key])) {
                    self::assertSame(
                        $canonical->dimension,
                        $this->units->get($d[$key])->dimension,
                        \sprintf('%s: %s is not a %s', $d['slug'], $d[$key], $canonical->dimension->value),
                    );
                }
            }
        }
    }

    /** A canonical unit that is not its dimension's canonical one breaks every conversion. */
    public function testCanonicalUnitsAreCanonical(): void
    {
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            if (!isset($d['unit'])) {
                continue;
            }

            self::assertTrue(
                $this->units->get($d['unit'])->isCanonical(),
                \sprintf('%s stores values in "%s", which is not a canonical unit', $d['slug'], $d['unit']),
            );
        }
    }

    /** Text, boolean and ratio carry no unit; everything numeric that is not a ratio does. */
    public function testUnitsArePresentExactlyWhereTheTypeNeedsOne(): void
    {
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            $needsUnit = $d['type']->hasUnit();
            $hasUnit = isset($d['unit']);

            if (!$needsUnit) {
                self::assertFalse($hasUnit, \sprintf('%s is %s and should carry no unit', $d['slug'], $d['type']->value));
                continue;
            }

            // Tyre widths and aspect ratios are printed as bare numbers.
            if (!$hasUnit) {
                self::assertSame(DataType::Integer, $d['type'], \sprintf('%s has no unit', $d['slug']));
            }
        }
    }

    public function testEveryAttributeIsLabelledInBothLocales(): void
    {
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            foreach (['en', 'uk'] as $locale) {
                self::assertArrayHasKey($locale, $d, $d['slug'].' has no '.$locale.' label');
                self::assertNotSame('', trim($d[$locale]));
            }
        }
    }

    /**
     * The two attributes the seed sheets disagree about are the ones that have
     * to declare a convention. Losing either declaration is exactly the
     * regression `repo-and-ci` asks a test to catch.
     */
    public function testTheContestedAttributesDeclareAConvention(): void
    {
        $byslug = [];
        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $byslug[$row['definition']['slug']] = $row['definition'];
        }

        self::assertSame(
            \App\Enum\MeasurementConvention::RakeFromVertical,
            $byslug['rake']['convention'] ?? null,
            'rake must state which baseline it is measured from',
        );
        self::assertSame(
            \App\Enum\MeasurementConvention::TorqueAtMotorShaft,
            $byslug['torque']['convention'] ?? null,
            'torque must state where in the driveline it is measured',
        );
    }
}
