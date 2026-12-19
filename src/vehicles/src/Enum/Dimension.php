<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The physical dimension a unit measures. Two units convert into each other
 * only within one dimension, which is what stops `264 lbs` being read as a
 * length because somebody typed the wrong unit into the wrong attribute.
 */
enum Dimension: string
{
    case Mass = 'mass';
    case Length = 'length';
    case Power = 'power';
    case Torque = 'torque';
    case Voltage = 'voltage';
    case Current = 'current';
    case Charge = 'charge';
    case Energy = 'energy';
    case Frequency = 'frequency';
    case Angle = 'angle';
    case Time = 'time';
    case Speed = 'speed';
    case Volume = 'volume';
    case RotationalSpeed = 'rotational_speed';
    case Dimensionless = 'dimensionless';

    /**
     * The unit every value of this dimension is stored in.
     *
     * SI where SI has a unit anybody actually uses for the quantity, and the
     * settled conventional unit where it does not: nobody publishes motor
     * speed in reciprocal seconds or a steering head angle in radians.
     */
    public function canonicalUnit(): string
    {
        return match ($this) {
            self::Mass => 'kg',
            self::Length => 'm',
            self::Power => 'W',
            self::Torque => 'N·m',
            self::Voltage => 'V',
            self::Current => 'A',
            self::Charge => 'C',
            self::Energy => 'J',
            self::Frequency => 'Hz',
            self::Angle => '°',
            self::Time => 's',
            self::Speed => 'm/s',
            self::Volume => 'L',
            self::RotationalSpeed => 'rpm',
            self::Dimensionless => '',
        };
    }
}
