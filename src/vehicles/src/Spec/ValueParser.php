<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\DataType;
use App\Spec\Exception\UnknownUnitException;
use App\Spec\Exception\ValueParseException;

/**
 * Turns what a source printed into a typed value.
 *
 * The attribute's data type is decided in the registry before any value
 * arrives, so this parser is always told what it is reading and fails loudly
 * when the string does not fit. That is deliberate: an importer that guesses
 * writes half a vehicle and leaves nobody to notice.
 */
final readonly class ValueParser
{
    /**
     * Strings that mean "the source did not say".
     *
     * `fehlende variable` is German for "missing variable" — KTM's own
     * template placeholder, printed on a customer-facing spec sheet under
     * Wheelbase.
     */
    private const array UNKNOWN_MARKERS = [
        'fehlende variable',
        'missing variable',
        'n/a',
        'n.a.',
        'na',
        'tbd',
        'tba',
        '?',
        '-',
        '--',
        '—',
        '–',
        'unknown',
        'not published',
        'not stated',
        'not specified',
    ];

    private const array TRUE_WORDS = ['yes', 'true', 'y', '1', 'standard', 'included'];
    private const array FALSE_WORDS = ['no', 'false', 'n', '0', 'none', 'not available'];

    public function __construct(private UnitRegistry $units)
    {
    }

    /**
     * @param string|null $row a label for the error message, so a failed import
     *                         names the row rather than the exception's stack
     *
     * @throws ValueParseException
     */
    public function parse(?string $raw, DataType $expected, ?string $row = null): ParsedValue
    {
        $original = null === $raw ? '' : trim($raw);

        if ('' === $original || $this->looksUnknown($original)) {
            return ParsedValue::unknown($expected, $original, '' === $original ? null : $original);
        }

        return match ($expected) {
            DataType::Ratio => $this->parseRatio($original, $row),
            DataType::Range => $this->parseRange($original, $row),
            DataType::Decimal => $this->parseDecimal($original, $row),
            DataType::Integer => $this->parseInteger($original, $row),
            DataType::Boolean => $this->parseBoolean($original, $row),
            DataType::Enumeration => ParsedValue::enumeration(self::collapseSpace($original), $original),
            DataType::Text => ParsedValue::text(self::collapseSpace($original), $original),
        };
    }

    private function looksUnknown(string $raw): bool
    {
        return \in_array(mb_strtolower(self::collapseSpace($raw), 'UTF-8'), self::UNKNOWN_MARKERS, true);
    }

    private function parseRatio(string $raw, ?string $row): ParsedValue
    {
        if (!preg_match('/^\s*(\d+)\s*[:\/]\s*(\d+)\s*$/', $raw, $m)) {
            throw new ValueParseException($raw, DataType::Ratio, 'expected two whole numbers separated by ":"', $row);
        }

        if (0 === (int) $m[2]) {
            throw new ValueParseException($raw, DataType::Ratio, 'the second term is zero', $row);
        }

        return ParsedValue::ratio((int) $m[1], (int) $m[2], $raw);
    }

    private function parseRange(string $raw, ?string $row): ParsedValue
    {
        // "90 - 265 V", "90V-265V", "50 – 60 HZ", "3 to 5 kW".
        $pattern = '/^\s*([+-]?[\d.,\s]+?)\s*([^\s\d,.+-][^\d]*)?\s*(?:-|–|—|\.\.|to|bis)\s*'
            .'([+-]?[\d.,\s]+?)\s*([^\s\d,.+-][^\d]*)?\s*$/iu';

        if (!preg_match($pattern, $raw, $m)) {
            throw new ValueParseException($raw, DataType::Range, 'expected "min - max" with an optional unit', $row);
        }

        $min = $this->toFloat($m[1], $raw, DataType::Range, $row);
        $max = $this->toFloat($m[3], $raw, DataType::Range, $row);

        if ($min > $max) {
            throw new ValueParseException($raw, DataType::Range, 'the minimum is larger than the maximum', $row);
        }

        $minUnit = $this->unitOrNull('' === $m[2] ? null : $m[2], $raw, DataType::Range, $row);
        $maxUnit = $this->unitOrNull($m[4] ?? null, $raw, DataType::Range, $row);

        if (null !== $minUnit && null !== $maxUnit && $minUnit !== $maxUnit) {
            throw new ValueParseException($raw, DataType::Range, 'the two ends carry different units', $row);
        }

        return ParsedValue::range($min, $max, $maxUnit ?? $minUnit, $raw);
    }

    private function parseDecimal(string $raw, ?string $row): ParsedValue
    {
        [$number, $unit] = $this->splitNumberAndUnit($raw, DataType::Decimal, $row);

        return ParsedValue::decimal($number, $unit, $raw);
    }

    private function parseInteger(string $raw, ?string $row): ParsedValue
    {
        [$number, $unit] = $this->splitNumberAndUnit($raw, DataType::Integer, $row);

        if ((float) (int) $number !== $number) {
            throw new ValueParseException($raw, DataType::Integer, 'it has a fractional part', $row);
        }

        return ParsedValue::integer((int) $number, $unit, $raw);
    }

    private function parseBoolean(string $raw, ?string $row): ParsedValue
    {
        $word = mb_strtolower(self::collapseSpace($raw), 'UTF-8');

        if (\in_array($word, self::TRUE_WORDS, true)) {
            return ParsedValue::boolean(true, $raw);
        }

        if (\in_array($word, self::FALSE_WORDS, true)) {
            return ParsedValue::boolean(false, $raw);
        }

        throw new ValueParseException($raw, DataType::Boolean, 'it is neither a yes nor a no', $row);
    }

    /** @return array{float, string|null} */
    private function splitNumberAndUnit(string $raw, DataType $expected, ?string $row): array
    {
        if (!preg_match('/^\s*([+-]?[\d.,\s]*\d)\s*(.*)$/u', $raw, $m)) {
            throw new ValueParseException($raw, $expected, 'it does not start with a number', $row);
        }

        return [
            $this->toFloat($m[1], $raw, $expected, $row),
            $this->unitOrNull('' === trim($m[2]) ? null : $m[2], $raw, $expected, $row),
        ];
    }

    private function unitOrNull(?string $spelling, string $raw, DataType $expected, ?string $row): ?string
    {
        if (null === $spelling || '' === trim($spelling)) {
            return null;
        }

        try {
            return $this->units->get(trim($spelling))->symbol;
        } catch (UnknownUnitException $e) {
            throw new ValueParseException($raw, $expected, \sprintf('"%s" is not a unit the registry knows', trim($spelling)), $row);
        }
    }

    /**
     * Read a number whose decimal separator is whatever the source felt like.
     *
     * The KTM sheet prints `50,4 V` and `37.6 NM` on the same page, so neither
     * separator can be assumed. Both are read; neither original string is
     * rewritten in storage.
     */
    public function toFloat(string $raw, string $context, DataType $expected, ?string $row = null): float
    {
        $s = str_replace(["\u{00A0}", "\u{202F}", "\u{2009}", ' '], '', trim($raw));

        $sign = 1.0;
        if (str_starts_with($s, '-')) {
            $sign = -1.0;
            $s = substr($s, 1);
        } elseif (str_starts_with($s, '+')) {
            $s = substr($s, 1);
        }

        $hasComma = str_contains($s, ',');
        $hasDot = str_contains($s, '.');

        if ($hasComma && $hasDot) {
            // Whichever comes last is the decimal separator; the other groups
            // thousands. "1.234,5" and "1,234.5" both mean 1234.5.
            $decimal = strrpos($s, ',') > strrpos($s, '.') ? ',' : '.';
            $grouping = ',' === $decimal ? '.' : ',';
            $s = str_replace($grouping, '', $s);
            $s = str_replace($decimal, '.', $s);
        } elseif ($hasComma) {
            // A lone comma is a decimal separator unless the digits around it
            // spell out thousands groups: "1,234" is 1234, "50,4" is 50.4.
            $s = preg_match('/^\d{1,3}(,\d{3})+$/', $s)
                ? str_replace(',', '', $s)
                : str_replace(',', '.', $s);
        } elseif ($hasDot && preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
            // "1.234.567" can only be grouping — a single "1.234" stays 1.234,
            // because a lone three-digit fraction is far more common in a spec
            // sheet than European grouping under ten thousand.
            $s = str_replace('.', '', $s);
        }

        if (!preg_match('/^\d+(\.\d+)?$/', $s)) {
            throw new ValueParseException($context, $expected, \sprintf('"%s" is not a number', trim($raw)), $row);
        }

        return $sign * (float) $s;
    }

    private static function collapseSpace(string $s): string
    {
        return trim((string) preg_replace('/(*UCP)\s+/u', ' ', $s));
    }
}
