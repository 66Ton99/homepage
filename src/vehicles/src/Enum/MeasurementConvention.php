<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How a quantity was measured.
 *
 * The reason this exists: KTM publishes a steering head angle of `65.6°`
 * measured from horizontal and Stark publishes a rake of `26.1°` measured from
 * vertical. They describe nearly the same geometry — a table showing 65.6
 * against 26.1 is not imprecise, it is false. Torque is the same story with a
 * factor of about 28 between the two measuring points.
 *
 * An attribute declares its convention; a value may override it. Two values
 * only share a comparison row when their conventions are equal or a conversion
 * between them is declared in {@see \App\Spec\ConventionConverter}.
 */
enum MeasurementConvention: string
{
    /** No convention applies — the quantity is measured only one way. */
    case None = 'none';

    // Steering geometry. These two sum to 90°.
    case RakeFromVertical = 'rake_from_vertical';
    case RakeFromHorizontal = 'rake_from_horizontal';

    // Torque, by where in the driveline it is measured. No conversion between
    // them: total reduction is not published for either seed vehicle.
    case TorqueAtMotorShaft = 'torque_at_motor_shaft';
    case TorqueAtRearWheel = 'torque_at_rear_wheel';

    // Mass, by what is included.
    case WeightDry = 'weight_dry';
    case WeightKerb = 'weight_kerb';

    // Ride-height conditions. Stark publishes seat height under two of them.
    case Unqualified = 'unqualified';
    case FullyExtended = 'fully_extended';
    case StaticSag = 'static_sag';

    /** Translation key for the annotation shown beside a value. */
    public function labelKey(): string
    {
        return 'convention.'.$this->value;
    }
}
