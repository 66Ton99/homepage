<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\MeasurementConvention as C;

/**
 * Whether two measurement conventions can share a comparison row, and how to
 * move a value between them when they can.
 *
 * Only conversions that are *declared* here exist. Everything else is
 * incomparable by default, which is the whole point: KTM's `37.6 N·m` at the
 * motor shaft and Stark's `764 lbf·ft` at the rear wheel are the same
 * attribute and a different physical quantity, and no amount of unit
 * conversion bridges them. The comparison view annotates that row with both
 * measuring points and declines to name a winner.
 */
final class ConventionConverter
{
    /**
     * Declared conversions, keyed "from|to". Each is its own inverse here,
     * registered in both directions.
     *
     * Steering geometry is the only pair with an exact relation: a steering
     * head angle measured from horizontal and a rake measured from vertical
     * are complementary, summing to 90°.
     *
     * @var array<string, \Closure(float): float>
     */
    private array $conversions;

    public function __construct()
    {
        $complement = static fn (float $degrees): float => 90.0 - $degrees;

        $this->conversions = [
            self::key(C::RakeFromHorizontal, C::RakeFromVertical) => $complement,
            self::key(C::RakeFromVertical, C::RakeFromHorizontal) => $complement,
        ];
    }

    private static function key(C $from, C $to): string
    {
        return $from->value.'|'.$to->value;
    }

    /**
     * Conventions that mean "nothing in particular". A value carrying one of
     * these sits happily beside a value carrying another, because neither
     * claims a measuring point.
     */
    private static function isNeutral(C $convention): bool
    {
        return C::None === $convention || C::Unqualified === $convention;
    }

    public function canConvert(C $from, C $to): bool
    {
        return $from === $to || isset($this->conversions[self::key($from, $to)]);
    }

    /**
     * May these two values share one comparison row?
     *
     * Equal conventions may; a declared conversion may; a neutral convention
     * beside a specific one may not — an unqualified seat height is not
     * knowingly "fully extended", and pretending otherwise invents a fact.
     */
    public function isComparable(C $from, C $to): bool
    {
        if ($from === $to) {
            return true;
        }

        if (self::isNeutral($from) && self::isNeutral($to)) {
            return true;
        }

        return $this->canConvert($from, $to);
    }

    /**
     * @throws \LogicException when no conversion is declared — callers ask
     *                         {@see canConvert()} first; reaching this is a bug
     */
    public function convert(float $value, C $from, C $to): float
    {
        if ($from === $to) {
            return $value;
        }

        $conversion = $this->conversions[self::key($from, $to)] ?? null;
        if (null === $conversion) {
            throw new \LogicException(\sprintf(
                'No conversion is declared from "%s" to "%s"; these values are not comparable.',
                $from->value,
                $to->value,
            ));
        }

        return $conversion($value);
    }

    /**
     * Convert into the attribute's declared convention where possible, and say
     * whether that happened. The caller shows a converted value differently
     * from a quoted one.
     *
     * @return array{value: float, converted: bool, comparable: bool}
     */
    public function normalise(float $value, C $valueConvention, C $attributeConvention): array
    {
        if ($valueConvention === $attributeConvention) {
            return ['value' => $value, 'converted' => false, 'comparable' => true];
        }

        if ($this->canConvert($valueConvention, $attributeConvention)) {
            return [
                'value' => $this->convert($value, $valueConvention, $attributeConvention),
                'converted' => true,
                'comparable' => true,
            ];
        }

        return [
            'value' => $value,
            'converted' => false,
            'comparable' => $this->isComparable($valueConvention, $attributeConvention),
        ];
    }
}
