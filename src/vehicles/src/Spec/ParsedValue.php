<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\DataType;

/**
 * What a source string turned out to be, before anything is stored.
 *
 * The verbatim `original` travels with it all the way into the database: a
 * comparison needs the converted number, a citation needs the source's own
 * wording, and rewriting `50,4 V` into `50.4 V` on the way in loses the
 * second one for good.
 */
final readonly class ParsedValue
{
    private function __construct(
        public DataType $dataType,
        public string $original,
        public bool $isUnknown = false,
        public ?float $number = null,
        public ?float $min = null,
        public ?float $max = null,
        public ?int $numerator = null,
        public ?int $denominator = null,
        public ?string $text = null,
        public ?bool $boolean = null,
        public ?string $unit = null,
        public ?string $note = null,
    ) {
    }

    /**
     * A value the source did not give — or gave as a placeholder.
     *
     * The placeholder itself survives in `note`, never as the value: KTM's
     * `FEHLENDE VARIABLE` is a template variable that leaked into a printed
     * spec sheet, and a wiki that stores it as text will eventually render it,
     * sort by it and average it.
     */
    public static function unknown(DataType $dataType, string $original, ?string $note = null): self
    {
        return new self($dataType, $original, isUnknown: true, note: $note ?? $original);
    }

    public static function decimal(float $number, ?string $unit, string $original): self
    {
        return new self(DataType::Decimal, $original, number: $number, unit: $unit);
    }

    public static function integer(int $number, ?string $unit, string $original): self
    {
        return new self(DataType::Integer, $original, number: (float) $number, unit: $unit);
    }

    public static function range(float $min, float $max, ?string $unit, string $original): self
    {
        return new self(DataType::Range, $original, min: $min, max: $max, unit: $unit);
    }

    public static function ratio(int $numerator, int $denominator, string $original): self
    {
        return new self(
            DataType::Ratio,
            $original,
            number: $denominator > 0 ? $numerator / $denominator : null,
            numerator: $numerator,
            denominator: $denominator,
        );
    }

    public static function text(string $text, string $original): self
    {
        return new self(DataType::Text, $original, text: $text);
    }

    public static function boolean(bool $value, string $original): self
    {
        return new self(DataType::Boolean, $original, boolean: $value);
    }

    public static function enumeration(string $value, string $original): self
    {
        return new self(DataType::Enumeration, $original, text: $value);
    }
}
