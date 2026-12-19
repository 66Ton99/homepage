<?php

declare(strict_types=1);

namespace App\Tests\Spec;

use App\Enum\MeasurementConvention as C;
use App\Spec\ConventionConverter;
use PHPUnit\Framework\TestCase;

final class ConventionConverterTest extends TestCase
{
    private ConventionConverter $conventions;

    protected function setUp(): void
    {
        $this->conventions = new ConventionConverter();
    }

    /**
     * seed-edge-cases 4. KTM's 65.6° is measured from horizontal, Stark's
     * 26.1° from vertical. They sum to about 90 and describe nearly the same
     * geometry; a table showing 65.6 against 26.1 reports a difference that
     * does not exist.
     */
    public function testSteeringHeadAngleConvertsToRake(): void
    {
        self::assertTrue($this->conventions->canConvert(C::RakeFromHorizontal, C::RakeFromVertical));
        self::assertEqualsWithDelta(
            24.4,
            $this->conventions->convert(65.6, C::RakeFromHorizontal, C::RakeFromVertical),
            1e-9,
        );
    }

    public function testRakeConvertsBackToSteeringHeadAngle(): void
    {
        self::assertEqualsWithDelta(
            63.9,
            $this->conventions->convert(26.1, C::RakeFromVertical, C::RakeFromHorizontal),
            1e-9,
        );
    }

    /**
     * seed-edge-cases 5, and the regression the repo-and-ci delta names: the
     * two torque measuring points differ by the driveline reduction, which
     * neither manufacturer publishes. Declaring a conversion between them
     * would invent a number.
     */
    public function testTorqueMeasuringPointsAreNotConvertible(): void
    {
        self::assertFalse($this->conventions->canConvert(C::TorqueAtMotorShaft, C::TorqueAtRearWheel));
        self::assertFalse($this->conventions->isComparable(C::TorqueAtMotorShaft, C::TorqueAtRearWheel));
    }

    public function testConvertingWithoutADeclaredConversionThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->conventions->convert(37.6, C::TorqueAtMotorShaft, C::TorqueAtRearWheel);
    }

    /**
     * seed-edge-cases 12. Stark gives seat height fully extended and at static
     * sag. Neither is the other, and neither is an unqualified seat height.
     */
    public function testRideHeightConditionsAreNotInterchangeable(): void
    {
        self::assertFalse($this->conventions->isComparable(C::FullyExtended, C::StaticSag));
        self::assertFalse($this->conventions->isComparable(C::Unqualified, C::FullyExtended));
    }

    public function testNeutralConventionsSitTogether(): void
    {
        self::assertTrue($this->conventions->isComparable(C::None, C::Unqualified));
        self::assertTrue($this->conventions->isComparable(C::WeightDry, C::WeightDry));
    }

    public function testNormaliseReportsWhetherItConverted(): void
    {
        $converted = $this->conventions->normalise(65.6, C::RakeFromHorizontal, C::RakeFromVertical);
        self::assertTrue($converted['converted']);
        self::assertTrue($converted['comparable']);
        self::assertEqualsWithDelta(24.4, $converted['value'], 1e-9);

        $quoted = $this->conventions->normalise(26.1, C::RakeFromVertical, C::RakeFromVertical);
        self::assertFalse($quoted['converted']);
        self::assertSame(26.1, $quoted['value']);

        $incomparable = $this->conventions->normalise(1035.8, C::TorqueAtRearWheel, C::TorqueAtMotorShaft);
        self::assertFalse($incomparable['comparable']);
        self::assertSame(1035.8, $incomparable['value'], 'an unconvertible value is left exactly as it was');
    }
}
