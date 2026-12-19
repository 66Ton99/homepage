<?php

declare(strict_types=1);

namespace App\Tests\Import;

use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;
use App\Enum\MeasurementConvention;
use App\Import\FixtureImporter;
use App\Import\ImportException;
use App\Repository\VehicleRepository;
use App\Spec\ConventionConverter;
use App\Tests\Support\DatabaseTestCase;

/**
 * The fourteen things two real spec sheets already break.
 *
 * `reference/seed-edge-cases.md` catalogues them and task 5.4 asks for a test
 * per case. Each test below names its number. None of this is speculative:
 * every case comes from the KTM Freeride E sheet or the Stark VARG EX product
 * page.
 */
final class SeedEdgeCasesTest extends DatabaseTestCase
{
    private FixtureImporter $importer;
    private VehicleRepository $vehicles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importer = self::getContainer()->get(FixtureImporter::class);
        $this->vehicles = self::getContainer()->get(VehicleRepository::class);

        // The KTM sheet is a PDF that is not in this repository. The importer
        // hashes whatever stands in for it, which is exactly the behaviour
        // case 14 asks for.
        $this->importSeeds();
    }

    /** 1. Placeholders leak into published documents. */
    public function testPrintedPlaceholderIsStoredAsUnknown(): void
    {
        $wheelbase = $this->value('ktm', 'freeride-e-2027', 'wheelbase');

        self::assertTrue($wheelbase->isUnknown());
        self::assertNull($wheelbase->getValueCanonical());
        self::assertStringContainsString('FEHLENDE VARIABLE', (string) $wheelbase->getNote());
        self::assertStringNotContainsString('FEHLENDE', (string) $wheelbase->getValueText());
    }

    /** 2. Decimal separators are inconsistent inside one document. */
    public function testBothDecimalSeparatorsFromOneSheetReachCanonical(): void
    {
        // "19,2 KW" and "37.6 NM" are printed on the same page.
        self::assertEqualsWithDelta(19_200.0, $this->value('ktm', 'freeride-e-2027', 'max_power')->getValueCanonical(), 0.001);
        self::assertEqualsWithDelta(37.6, $this->value('ktm', 'freeride-e-2027', 'torque')->getValueCanonical(), 0.001);
        self::assertSame('19,2 KW', $this->value('ktm', 'freeride-e-2027', 'max_power')->getValueOriginal());
    }

    /** 3. Unit systems are mixed across sources. */
    public function testImperialAndMetricWeightsShareOneCanonicalUnit(): void
    {
        $ktm = $this->value('ktm', 'freeride-e-2027', 'dry_weight');
        $stark = $this->value('stark', 'varg-ex-2025', 'dry_weight');

        self::assertEqualsWithDelta(112.0, $ktm->getValueCanonical(), 0.001);
        self::assertEqualsWithDelta(119.748, $stark->getValueCanonical(), 0.001);
        self::assertSame('264 lbs', $stark->getValueOriginal(), 'the citation shows what the source said');
        self::assertSame('lb', $stark->getUnitOriginal());
    }

    /** 4. Angles are measured from perpendicular baselines. */
    public function testSteeringHeadAngleAndRakeConvertOntoOneBaseline(): void
    {
        $conventions = new ConventionConverter();

        $ktm = $this->value('ktm', 'freeride-e-2027', 'rake');
        $stark = $this->value('stark', 'varg-ex-2025', 'rake');

        self::assertSame(MeasurementConvention::RakeFromHorizontal, $ktm->getConvention());
        self::assertSame(MeasurementConvention::RakeFromVertical, $stark->getConvention());

        $ktmFromVertical = $conventions->convert(
            (float) $ktm->getValueCanonical(),
            $ktm->getConvention(),
            MeasurementConvention::RakeFromVertical,
        );

        // 24.4° against 26.1° — close, as the geometry says. Showing the raw
        // 65.6 against 26.1 would report a difference that does not exist.
        self::assertEqualsWithDelta(24.4, $ktmFromVertical, 0.001);
        self::assertEqualsWithDelta(1.7, abs($ktmFromVertical - (float) $stark->getValueCanonical()), 0.001);
        self::assertSame('65.6 °', $ktm->getValueOriginal());
    }

    /** 5. Torque is quoted at different points in the driveline. */
    public function testTorqueAtDifferentPointsIsNotComparable(): void
    {
        $conventions = new ConventionConverter();

        $ktm = $this->value('ktm', 'freeride-e-2027', 'torque');
        $stark = $this->value('stark', 'varg-ex-2025', 'torque');

        self::assertSame(MeasurementConvention::TorqueAtMotorShaft, $ktm->getConvention());
        self::assertSame(MeasurementConvention::TorqueAtRearWheel, $stark->getConvention());
        self::assertFalse($conventions->isComparable($ktm->getConvention(), $stark->getConvention()));

        // Both reach canonical N·m — the conversion that *is* valid — and the
        // factor of ~28 between them is a fact about where they were measured.
        self::assertEqualsWithDelta(1035.845, $stark->getValueCanonical(), 0.001);
    }

    /** 6. One printed row can hold two quantities. */
    public function testOneRowSplitsIntoTwoAttributes(): void
    {
        $voltage = $this->value('ktm', 'freeride-e-2027', 'charger_line_voltage');
        $frequency = $this->value('ktm', 'freeride-e-2027', 'charger_line_frequency');

        self::assertEqualsWithDelta(90.0, $voltage->getValueMin(), 0.001);
        self::assertEqualsWithDelta(265.0, $voltage->getValueMax(), 0.001);
        self::assertEqualsWithDelta(50.0, $frequency->getValueMin(), 0.001);
        self::assertEqualsWithDelta(60.0, $frequency->getValueMax(), 0.001);
    }

    /** 7. Ranges are values, not text. */
    public function testRangesKeepBothEnds(): void
    {
        $voltage = $this->value('ktm', 'freeride-e-2027', 'charger_line_voltage');

        self::assertNull($voltage->getValueText(), 'a range is not a string');
        self::assertNotNull($voltage->getValueMin());
        self::assertNotNull($voltage->getValueMax());
    }

    /** 8. Ratios are values, not text. */
    public function testRatioKeepsBothTerms(): void
    {
        $ratio = $this->value('ktm', 'freeride-e-2027', 'secondary_gear_ratio');

        self::assertSame(13, $ratio->getRatioNumerator());
        self::assertSame(50, $ratio->getRatioDenominator());
        self::assertEqualsWithDelta(0.26, $ratio->getValueCanonical(), 1e-9, 'and a number that sorts');
    }

    /** 9. Attributes repeat across printed sections. */
    public function testAnAttributePrintedTwiceIsStoredOnce(): void
    {
        // The KTM sheet prints the steering head angle under both CHASSIS and
        // SUSPENSION with the same value.
        $rakes = array_filter(
            $this->vehicle('ktm', 'freeride-e-2027')->getSpecValues()->toArray(),
            static fn (VehicleSpecValue $v): bool => 'rake' === $v->getAttribute()->getSlug(),
        );

        self::assertCount(1, $rakes);
        self::assertSame('chassis', reset($rakes)->getAttribute()->getGroup()->getSlug());
    }

    /** 10. Labels lie about the vehicle. */
    public function testFuelLabelOnAnElectricBikeMapsToDryWeight(): void
    {
        // KTM prints "Weight (without fuel)" on a battery-electric motorcycle.
        $weight = $this->value('ktm', 'freeride-e-2027', 'dry_weight');

        self::assertSame(MeasurementConvention::WeightDry, $weight->getConvention());
        self::assertSame('112 KG', $weight->getValueOriginal());
    }

    /** 11. One model year can have several power levels. */
    public function testTwoPowerLevelsBecomeTwoVariants(): void
    {
        $stark = $this->vehicle('stark', 'varg-ex-2025');

        self::assertCount(2, $stark->getVariants());

        $powers = [];
        foreach ($stark->getSpecValues() as $value) {
            if ('max_power' === $value->getAttribute()->getSlug()) {
                $powers[$value->getVariant()?->getSlug() ?? '-'] = round((float) $value->getValueCanonical());
            }
        }

        self::assertSame(['60-hp' => 44742.0, '80-hp' => 59656.0], $powers);
    }

    /** 12. The same quantity is measured under different conditions. */
    public function testTwoSeatHeightsCoexistUnderTheirOwnConditions(): void
    {
        $heights = [];
        foreach ($this->vehicle('stark', 'varg-ex-2025')->getSpecValues() as $value) {
            if ('seat_height' === $value->getAttribute()->getSlug()) {
                $heights[$value->getConvention()->value] = round((float) $value->getValueCanonical(), 4);
            }
        }

        self::assertSame(
            ['fully_extended' => 0.99, 'static_sag' => 0.966],
            $heights,
            'two condition-qualified values, not one averaged number',
        );
    }

    /** 13. Composite strings hide structured data. */
    public function testCompositeStringsStayTextForNow(): void
    {
        $handlebar = $this->value('ktm', 'freeride-e-2027', 'handlebar');

        self::assertSame('PRO TAPER, ALUMINUM Ø 28/22 MM', $handlebar->getValueText());
        // But the rim and tyre numbers the sheet does print separately are
        // stored separately, so a later filter has something to work with.
        self::assertEqualsWithDelta(90.0, $this->value('ktm', 'freeride-e-2027', 'front_tyre_width')->getValueCanonical(), 0.001);
        self::assertEqualsWithDelta(140.0, $this->value('stark', 'varg-ex-2025', 'rear_tyre_width')->getValueCanonical(), 0.001);
    }

    /** 14. Sources age differently and must stay re-checkable. */
    public function testFileSourcesCarryAChecksumAndPagesCarryAUrl(): void
    {
        $ktmSource = $this->value('ktm', 'freeride-e-2027', 'dry_weight')->getSource();
        $starkSource = $this->value('stark', 'varg-ex-2025', 'dry_weight')->getSource();

        self::assertNotNull($ktmSource);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $ktmSource->getFileSha256());
        self::assertSame('2026-08-21', $ktmSource->getRetrievedAt()->format('Y-m-d'));

        self::assertNotNull($starkSource);
        self::assertSame('https://starkfuture.com/products/stark-varg-ex', $starkSource->getUrl());
        self::assertSame('2026-08-21', $starkSource->getRetrievedAt()->format('Y-m-d'));
    }

    /**
     * A value nobody published stays unknown even when a related one is
     * available.
     *
     * Stark publishes the pack in energy, not in amp-hours. Dividing the one
     * by the quoted voltage would produce a number with a citation attached to
     * it that the cited document does not contain — which is the failure mode
     * this whole model exists to prevent.
     */
    public function testARelatedPublishedValueDoesNotFillAnUnpublishedOne(): void
    {
        $capacity = $this->value('stark', 'varg-ex-2025', 'battery_capacity_charge');
        self::assertTrue($capacity->isUnknown());
        self::assertNull($capacity->getValueCanonical());

        $energy = $this->value('stark', 'varg-ex-2025', 'battery_energy');
        self::assertFalse($energy->isUnknown());
        self::assertSame('7.2 kWh', $energy->getValueOriginal());
    }

    /**
     * A value may cite a different document from the rest of its vehicle.
     *
     * The battery capacity is not on Stark's product page; a dated
     * specification sheet carries it. The citation has to name that sheet, not
     * the page, or it says the page contains something it does not.
     */
    public function testAValueCitesTheDocumentItActuallyCameFrom(): void
    {
        self::assertSame(
            'Stark Future',
            $this->value('stark', 'varg-ex-2025', 'wheelbase')->getSource()?->getPublisher(),
        );

        self::assertSame(
            'Cycle News',
            $this->value('stark', 'varg-ex-2025', 'battery_energy')->getSource()?->getPublisher(),
        );
    }

    /**
     * And the placeholder was checked a second time, against a different
     * document, before being accepted as a real absence.
     */
    public function testTheMissingWheelbaseWasVerifiedAgainstASecondSource(): void
    {
        $wheelbase = $this->value('ktm', 'freeride-e-2027', 'wheelbase');

        self::assertTrue($wheelbase->isUnknown());
        self::assertStringContainsString('live technical-specifications page', (string) $wheelbase->getNote());
        self::assertNotNull($wheelbase->getSource()?->getUrl(), 'the second check has a URL of its own');
    }

    /** A file source whose document is not on disk cannot be cited. */
    public function testMissingSourceDocumentStopsTheImport(): void
    {
        unlink(self::getContainer()->getParameter('app.source_directory').'/KTM-technical-specifications.pdf');

        $this->expectException(ImportException::class);
        $this->expectExceptionMessageMatches('/KTM-technical-specifications\.pdf/');
        $this->importer->importFile(\dirname(__DIR__, 2).'/fixtures/ktm-freeride-e-2027.yaml');
    }

    private function vehicle(string $make, string $slug): Vehicle
    {
        $vehicle = $this->vehicles->findByPath($make, $slug);
        self::assertNotNull($vehicle, $make.'/'.$slug.' was not imported');

        return $vehicle;
    }

    private function value(string $make, string $slug, string $attribute): VehicleSpecValue
    {
        foreach ($this->vehicle($make, $slug)->getSpecValues() as $value) {
            if ($attribute === $value->getAttribute()->getSlug()) {
                return $value;
            }
        }

        self::fail(\sprintf('%s/%s has no "%s" value', $make, $slug, $attribute));
    }
}
