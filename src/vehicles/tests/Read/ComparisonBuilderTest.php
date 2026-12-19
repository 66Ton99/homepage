<?php

declare(strict_types=1);

namespace App\Tests\Read;

use App\Entity\Vehicle;
use App\Enum\MeasurementConvention;
use App\Enum\UnitSystem;
use App\Import\FixtureImporter;
use App\Read\ComparisonBuilder;
use App\Read\SpecValueView;
use App\Repository\VehicleRepository;
use App\Tests\Support\DatabaseTestCase;

/**
 * The comparison, against the two vehicles it was designed around.
 *
 * Everything here is a requirement rather than a layout preference:
 * `read-pages` / *Comparison*, `spec-model` / *Measurement conventions*, and
 * `spec-model` / *Unknown excluded from aggregates*.
 */
final class ComparisonBuilderTest extends DatabaseTestCase
{
    private ComparisonBuilder $comparison;
    private VehicleRepository $vehicles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comparison = self::getContainer()->get(ComparisonBuilder::class);
        $this->vehicles = self::getContainer()->get(VehicleRepository::class);

        $this->importSeeds();
    }

    /**
     * `spec-model` / *Rake versus steering head angle*: both are converted to
     * the attribute's canonical convention before display, and the raw figures
     * are never shown as a direct comparison.
     */
    public function testRakeAndSteeringHeadAngleShareOneRowOnOneBaseline(): void
    {
        $rows = $this->rowsFor('rake');

        self::assertCount(1, $rows, 'a declared conversion exists, so these belong in one row');

        $row = $rows[0];
        self::assertSame(MeasurementConvention::RakeFromVertical, $row['convention']);
        self::assertNull($row['conventionNote'], 'one convention in the row means nothing to warn about');
        self::assertSame('Rake', $row['label'], 'and no measuring point needs appending');

        [$ktm, $stark] = [$row['cells'][0][0], $row['cells'][1][0]];

        self::assertEqualsWithDelta(24.4, $ktm->canonical, 0.001, "KTM's 65.6° from horizontal, put on the same baseline");
        self::assertTrue($ktm->converted, 'and marked as computed rather than quoted');
        self::assertSame('65.6 °', $ktm->original, 'while the source figure survives in the citation');

        self::assertEqualsWithDelta(26.1, $stark->canonical, 0.001);
        self::assertFalse($stark->reconciled, 'Stark already publishes it this way');
    }

    /**
     * `spec-model` / *Torque at different points*, and the SHALL NOT it sits
     * under: values with different conventions do not share a row unless a
     * declared conversion exists, and none does here.
     */
    public function testTorqueMeasuringPointsBecomeTwoAnnotatedRows(): void
    {
        $rows = $this->rowsFor('torque');

        self::assertCount(2, $rows);

        $byConvention = [];
        foreach ($rows as $row) {
            $byConvention[$row['convention']->value] = $row;
        }

        self::assertArrayHasKey('torque_at_motor_shaft', $byConvention);
        self::assertArrayHasKey('torque_at_rear_wheel', $byConvention);

        foreach ($byConvention as $row) {
            self::assertNotNull($row['conventionNote'], 'the row says the attribute was published two ways');
            self::assertStringContainsString('motor shaft', (string) $row['conventionNote']);
            self::assertStringContainsString('rear wheel', (string) $row['conventionNote']);

            // No verdict: a row holding one vehicle's figure has no ends to
            // mark, so nothing on this page says which bike "has more torque".
            self::assertFalse($row['differs']);
            self::assertNull($row['min']);
            self::assertNull($row['max']);
        }

        self::assertStringContainsString('motor shaft', $byConvention['torque_at_motor_shaft']['label']);
        self::assertStringContainsString('rear wheel', $byConvention['torque_at_rear_wheel']['label']);
    }

    /** seed-edge-cases 12: two conditions are two facts, never one average. */
    public function testSeatHeightSplitsByCondition(): void
    {
        $rows = $this->rowsFor('seat_height');

        $conventions = array_map(static fn (array $row): string => $row['convention']->value, $rows);
        sort($conventions);

        self::assertSame(['fully_extended', 'static_sag', 'unqualified'], $conventions);
    }

    /** `read-pages` / *Comparing across sources*: every row states the unit once. */
    public function testTheUnitIsStatedOnTheRowRatherThanInEveryCell(): void
    {
        $row = $this->rowsFor('dry_weight')[0];

        self::assertSame('kg', $row['unit']);

        foreach ($row['cells'] as $cell) {
            foreach ($cell as $view) {
                self::assertNotNull($view->canonical, 'both weights reach a comparable number');
            }
        }

        // 112 kg against 264 lbs. One of them is arithmetic, and says so.
        self::assertFalse($row['cells'][0][0]->converted);
        self::assertTrue($row['cells'][1][0]->converted);
        self::assertSame('264 lbs', $row['cells'][1][0]->original);
    }

    /**
     * `spec-model` / *Unknown excluded from aggregates*: an unknown carries no
     * number, so it cannot be a row's minimum. KTM publishes no wheelbase.
     */
    public function testUnknownValuesAreNotCountedAmongTheExtremes(): void
    {
        $row = $this->rowsFor('wheelbase')[0];

        $ktm = $row['cells'][0][0];
        self::assertTrue($ktm->unknown);
        self::assertNull($ktm->canonical, 'nothing for min() to find');

        self::assertNull($row['min'], 'one number is not a comparison');
        self::assertNull($row['max']);
        self::assertFalse($row['differs']);
    }

    /** Two real numbers, so the row's ends are marked — factually, not as a verdict. */
    public function testARowWithTwoNumbersCarriesItsExtremes(): void
    {
        $row = $this->rowsFor('rake')[0];

        self::assertTrue($row['differs']);
        self::assertEqualsWithDelta(24.4, $row['min'], 0.001);
        self::assertEqualsWithDelta(26.1, $row['max'], 0.001);
    }

    /**
     * The registry decides what is worth a column. A frame description is a
     * fact about one bike, not something to set against another.
     */
    public function testNonComparableAttributesAreLeftOut(): void
    {
        self::assertSame([], $this->rowsFor('frame_design'));
        self::assertNotSame([], $this->rowsFor('max_power'), 'but power certainly is');
    }

    /** A variant-specific value keeps its variant's name in the cell. */
    public function testVariantValuesStayLabelled(): void
    {
        $row = $this->rowsFor('max_power')[0];

        $variants = array_map(static fn (SpecValueView $v): ?string => $v->variant, $row['cells'][1]);
        sort($variants);

        self::assertSame(['60 hp', '80 hp'], $variants);
    }

    /**
     * "No value recorded" and "a value the source published as unknown" are
     * different answers, and the comparison keeps them apart: an empty cell
     * against a cell holding an unknown.
     */
    public function testAnAbsentValueIsAnEmptyCellRatherThanAnUnknown(): void
    {
        $rows = $this->rowsFor('torque');
        $motorShaft = array_values(array_filter(
            $rows,
            static fn (array $row): bool => MeasurementConvention::TorqueAtMotorShaft === $row['convention'],
        ))[0];

        self::assertNotSame([], $motorShaft['cells'][0], 'KTM measures at the shaft');
        self::assertSame([], $motorShaft['cells'][1], 'Stark records nothing at all for that point');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsFor(string $attribute): array
    {
        $groups = $this->comparison->build($this->pair(), UnitSystem::Metric, 'en');

        $rows = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                if ($attribute === $row['attribute']->getSlug()) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /** @return list<Vehicle> */
    private function pair(): array
    {
        $ktm = $this->vehicles->findByPath('ktm', 'freeride-e-2027');
        $stark = $this->vehicles->findByPath('stark', 'varg-ex-2025');

        self::assertNotNull($ktm);
        self::assertNotNull($stark);

        return [$ktm, $stark];
    }
}
