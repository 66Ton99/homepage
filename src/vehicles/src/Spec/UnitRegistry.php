<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\Dimension;
use App\Enum\UnitSystem;
use App\Spec\Exception\UnknownUnitException;

/**
 * Every unit the wiki knows, and how a source's spelling of one resolves.
 *
 * Sources shout: the KTM sheet prints `112 KG`, `910 MM`, `19,2 KW`, `37.6 NM`
 * and `480 MIN.` in uppercase, and Stark writes `26.1 º` with a masculine
 * ordinal rather than a degree sign. Lookup is therefore case-insensitive over
 * a normalised spelling, which is safe here because no two symbols in this
 * table collide once lowercased — {@see \App\Tests\Spec\UnitRegistryTest}
 * asserts that, so adding a colliding unit fails the suite rather than
 * silently resolving to whichever was registered first.
 */
final class UnitRegistry
{
    /** @var array<string, Unit> symbol => unit */
    private array $units = [];

    /** @var array<string, string> normalised spelling => symbol */
    private array $lookup = [];

    public function __construct()
    {
        foreach (self::definitions() as $unit) {
            $this->register($unit);
        }
    }

    /** @return list<Unit> */
    private static function definitions(): array
    {
        $M = UnitSystem::Metric;
        $I = UnitSystem::Imperial;

        return [
            // Mass. The pound is exact by definition since 1959.
            new Unit('kg', Dimension::Mass, 1.0, $M),
            new Unit('g', Dimension::Mass, 0.001, $M),
            new Unit('t', Dimension::Mass, 1000.0, $M),
            new Unit('lb', Dimension::Mass, 0.45359237, $I, ['lbs', 'pound', 'pounds']),
            new Unit('oz', Dimension::Mass, 0.028349523125, $I, ['ounce', 'ounces']),

            // Length.
            new Unit('m', Dimension::Length, 1.0, $M, ['metre', 'meter']),
            new Unit('mm', Dimension::Length, 0.001, $M),
            new Unit('cm', Dimension::Length, 0.01, $M),
            new Unit('km', Dimension::Length, 1000.0, $M),
            new Unit('in', Dimension::Length, 0.0254, $I, ['inch', 'inches', '"', "''"]),
            new Unit('ft', Dimension::Length, 0.3048, $I, ['foot', 'feet', "'"]),
            new Unit('mi', Dimension::Length, 1609.344, $I, ['mile', 'miles']),

            // Power. `hp` is the mechanical horsepower Stark quotes; PS is the
            // metric one, which is a different number and gets its own symbol.
            new Unit('W', Dimension::Power, 1.0, $M, ['watt', 'watts']),
            new Unit('kW', Dimension::Power, 1000.0, $M),
            new Unit('hp', Dimension::Power, 745.6998715822702, $I, ['bhp', 'horsepower']),
            new Unit('PS', Dimension::Power, 735.49875, $M, ['cv']),

            // Torque.
            new Unit('N·m', Dimension::Torque, 1.0, $M, ['nm', 'n.m', 'n-m', 'n m', 'newtonmetre', 'newton-metre']),
            new Unit('lbf·ft', Dimension::Torque, 1.3558179483314004, $I, [
                'ft-lb', 'ft-lbs', 'ftlb', 'ftlbs', 'ft lb', 'ft lbs', 'ft·lb',
                'lb-ft', 'lbft', 'lb ft', 'lbf-ft', 'pound-feet', 'pound-foot',
            ]),
            new Unit('kgf·m', Dimension::Torque, 9.80665, $M, ['kgm', 'kg-m', 'kgf-m']),

            // Electrical.
            new Unit('V', Dimension::Voltage, 1.0, null, ['volt', 'volts']),
            new Unit('kV', Dimension::Voltage, 1000.0),
            new Unit('mV', Dimension::Voltage, 0.001),
            new Unit('A', Dimension::Current, 1.0, null, ['amp', 'amps', 'ampere', 'amperes']),
            new Unit('mA', Dimension::Current, 0.001),
            new Unit('C', Dimension::Charge, 1.0, null, ['coulomb']),
            new Unit('Ah', Dimension::Charge, 3600.0, null, ['a·h', 'a-h', 'amp-hour', 'amp-hours', 'amphour']),
            new Unit('mAh', Dimension::Charge, 3.6),
            new Unit('J', Dimension::Energy, 1.0, null, ['joule', 'joules']),
            new Unit('Wh', Dimension::Energy, 3600.0, null, ['w·h', 'w-h', 'watt-hour', 'watt-hours']),
            new Unit('kWh', Dimension::Energy, 3_600_000.0, null, ['kw·h', 'kw-h']),
            new Unit('Hz', Dimension::Frequency, 1.0, null, ['hertz']),
            new Unit('kHz', Dimension::Frequency, 1000.0),

            // Angle. Sources spell the degree sign four ways.
            new Unit('°', Dimension::Angle, 1.0, null, ['deg', 'degree', 'degrees', 'º', '∘']),
            new Unit('rad', Dimension::Angle, 57.29577951308232, null, ['radian', 'radians']),

            // Time.
            new Unit('s', Dimension::Time, 1.0, null, ['sec', 'secs', 'second', 'seconds']),
            new Unit('ms', Dimension::Time, 0.001),
            new Unit('min', Dimension::Time, 60.0, null, ['min.', 'mins', 'minute', 'minutes']),
            new Unit('h', Dimension::Time, 3600.0, null, ['hr', 'hrs', 'hour', 'hours']),

            // Speed.
            new Unit('m/s', Dimension::Speed, 1.0, $M),
            new Unit('km/h', Dimension::Speed, 0.2777777777777778, $M, ['kmh', 'kph', 'km-h']),
            new Unit('mph', Dimension::Speed, 0.44704, $I, ['mi/h']),

            // Volume.
            new Unit('L', Dimension::Volume, 1.0, $M, ['l', 'lt', 'litre', 'litres', 'liter', 'liters']),
            new Unit('mL', Dimension::Volume, 0.001, $M, ['ml']),
            // Engine displacement, the way every spec sheet writes it.
            new Unit('cm³', Dimension::Volume, 0.001, $M, ['cc', 'ccm', 'cm3']),
            new Unit('gal', Dimension::Volume, 3.785411784, $I, ['gallon', 'gallons']),

            // Rotational speed.
            new Unit('rpm', Dimension::RotationalSpeed, 1.0, null, ['r/min', 'u/min', 'min-1']),
        ];
    }

    private function register(Unit $unit): void
    {
        $this->units[$unit->symbol] = $unit;
        foreach ([$unit->symbol, ...$unit->aliases] as $spelling) {
            $this->lookup[self::normalise($spelling)] = $unit->symbol;
        }
    }

    /**
     * Fold a source's spelling down to something lookup-able: trim, drop
     * non-breaking spaces, lowercase.
     *
     * Deliberately *not* stripping the trailing period — `MIN.` is registered
     * as an alias instead, because stripping punctuation blindly would turn
     * `n.m` and `nm` into the same key as `n m` and hide a real ambiguity.
     */
    public static function normalise(string $spelling): string
    {
        $spelling = str_replace(["\u{00A0}", "\u{202F}", "\u{2009}"], ' ', $spelling);
        $spelling = trim($spelling);

        return mb_strtolower($spelling, 'UTF-8');
    }

    public function has(string $spelling): bool
    {
        return isset($this->lookup[self::normalise($spelling)]);
    }

    /** @throws UnknownUnitException */
    public function get(string $spelling): Unit
    {
        $key = self::normalise($spelling);
        if (!isset($this->lookup[$key])) {
            throw new UnknownUnitException($spelling);
        }

        return $this->units[$this->lookup[$key]];
    }

    public function canonicalFor(Dimension $dimension): Unit
    {
        return $this->get($dimension->canonicalUnit());
    }

    /** @return list<Unit> */
    public function all(): array
    {
        return array_values($this->units);
    }

    /** @return list<Unit> every unit of one dimension */
    public function forDimension(Dimension $dimension): array
    {
        return array_values(array_filter(
            $this->units,
            static fn (Unit $u): bool => $u->dimension === $dimension,
        ));
    }
}
