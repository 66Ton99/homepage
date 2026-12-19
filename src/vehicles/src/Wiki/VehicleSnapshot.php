<?php

declare(strict_types=1);

namespace App\Wiki;

use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;

/**
 * A complete JSON copy of a vehicle at one moment.
 *
 * Every revision carries one. At this scale — hundreds of vehicles, tens of
 * attributes — a snapshot costs kilobytes and buys exact restores, an audit
 * trail that survives schema drift, and a one-query mass revert of a spammer.
 * Field-level deltas would be smaller and much harder to be sure about.
 *
 * Nothing here holds a database id: a snapshot is addressed by slugs, so it
 * still restores after rows have been renumbered, and two snapshots compare
 * without either side being loaded.
 */
final class VehicleSnapshot
{
    /** @return array<string, mixed> */
    public static function of(Vehicle $vehicle): array
    {
        $values = [];
        foreach ($vehicle->getSpecValues() as $value) {
            $values[$value->key()] = self::value($value);
        }
        ksort($values);

        $variants = [];
        foreach ($vehicle->getVariants() as $variant) {
            $variants[$variant->getSlug()] = [
                'name' => $variant->getName(),
                'ord' => $variant->getOrd(),
            ];
        }
        ksort($variants);

        $translations = [];
        foreach ($vehicle->getTranslations() as $translation) {
            $translations[$translation->getLocale()] = [
                'intro' => $translation->getIntro(),
                'body' => $translation->getBody(),
            ];
        }
        ksort($translations);

        return [
            'vehicle' => [
                'make' => $vehicle->getMake()->getSlug(),
                'slug' => $vehicle->getSlug(),
                'name' => $vehicle->getName(),
                'model_year' => $vehicle->getModelYear(),
                'category' => $vehicle->getCategory()->value,
                'propulsion' => $vehicle->getPropulsion()->value,
                'status' => $vehicle->getStatus()->value,
            ],
            'variants' => $variants,
            'translations' => $translations,
            'values' => $values,
        ];
    }

    /** @return array<string, mixed> */
    private static function value(VehicleSpecValue $value): array
    {
        return [
            'attribute' => $value->getAttribute()->getSlug(),
            'variant' => $value->getVariant()?->getSlug(),
            'convention' => $value->getOwnConvention()->value,
            'canonical' => $value->getValueCanonical(),
            'min' => $value->getValueMin(),
            'max' => $value->getValueMax(),
            'text' => $value->getValueText(),
            'bool' => $value->getValueBool(),
            'ratio' => null === $value->getRatioNumerator()
                ? null
                : [$value->getRatioNumerator(), $value->getRatioDenominator()],
            'original' => $value->getValueOriginal(),
            'unit_original' => $value->getUnitOriginal(),
            'unknown' => $value->isUnknown(),
            'note' => $value->getNote(),
            'source' => $value->getSource()?->getId(),
        ];
    }

    /**
     * Whether two snapshots say the same thing.
     *
     * `wiki-editing` / *Empty edit*: a submitted form that produces the
     * current snapshot creates no revision and tells the editor nothing
     * changed. `import-provenance` / *Running the importer twice* depends on
     * the same comparison.
     *
     * Both sides are canonicalised first, and that is not tidiness. MySQL's
     * native `JSON` column normalises the document it stores — it sorts object
     * keys and drops the original formatting — so a snapshot written and read
     * back is *not* the string that was written. Comparing the encodings
     * directly made every import look like a change and appended a revision
     * per run. SQLite keeps the text verbatim, so the local suite never saw
     * it; only the deployed database did.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public static function equal(array $a, array $b): bool
    {
        return json_encode(self::canonical($a)) === json_encode(self::canonical($b));
    }

    /**
     * The same data with every object key in one order, all the way down.
     *
     * Lists keep their order — the order of a list is data. Only string-keyed
     * maps are sorted, which is exactly the shape MySQL reorders.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function canonical(array $value): array
    {
        $sorted = $value;

        if (!array_is_list($sorted)) {
            ksort($sorted);
        }

        foreach ($sorted as $key => $item) {
            if (\is_array($item)) {
                $sorted[$key] = self::canonical($item);
            }
        }

        return $sorted;
    }
}
