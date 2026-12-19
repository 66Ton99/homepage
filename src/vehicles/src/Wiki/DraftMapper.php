<?php

declare(strict_types=1);

namespace App\Wiki;

use App\Entity\Vehicle;
use App\Enum\DataType;
use App\Enum\MeasurementConvention;
use App\Form\Model\SpecValueInput;
use App\Form\Model\VariantInput;
use App\Form\Model\VehicleDraft;
use App\Spec\Exception\ValueParseException;
use App\Spec\UnitConverter;
use App\Spec\ValueParser;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Between the edit form and a snapshot.
 *
 * The write path is deliberately the same one an import and a rollback take: a
 * form produces a snapshot, {@see SnapshotRestorer} applies it, and
 * {@see RevisionService} records it. Three ways in, one way through.
 */
final readonly class DraftMapper
{
    public function __construct(
        private ValueParser $parser,
        private UnitConverter $converter,
        private SluggerInterface $slugger,
    ) {
    }

    /** Fill a draft from the vehicle as it currently stands. */
    public function toDraft(Vehicle $vehicle, string $locale): VehicleDraft
    {
        $draft = new VehicleDraft();
        $draft->make = $vehicle->getMake();
        $draft->name = $vehicle->getName();
        $draft->slug = $vehicle->getSlug();
        $draft->modelYear = $vehicle->getModelYear();
        $draft->category = $vehicle->getCategory();
        $draft->propulsion = $vehicle->getPropulsion();
        $draft->status = $vehicle->getStatus();

        $translation = $vehicle->getTranslation($locale);
        $draft->intro = $translation?->getIntro();
        $draft->body = $translation?->getBody();

        foreach ($vehicle->getVariants() as $variant) {
            $input = new VariantInput();
            $input->slug = $variant->getSlug();
            $input->name = $variant->getName();
            $input->ord = $variant->getOrd();
            $draft->variants[] = $input;
        }

        foreach ($vehicle->getSpecValues() as $value) {
            $input = new SpecValueInput();
            $input->attribute = $value->getAttribute();
            $input->variant = $value->getVariant();
            $input->convention = $value->getOwnConvention();
            // What the source printed, not what the page shows: an editor
            // correcting a citation needs the citation, not a rounded figure
            // in whatever unit their session happens to prefer.
            $input->raw = $value->getValueOriginal();
            $input->unknown = $value->isUnknown();
            $input->note = $value->getNote();
            $input->source = $value->getSource();
            $draft->values[] = $input;
        }

        return $draft;
    }

    /**
     * Turn a submitted draft into a snapshot.
     *
     * @return array<string, mixed>
     *
     * @throws ValueParseException when a value does not fit its attribute's
     *                             type — which the form's own constraint has
     *                             already refused, so reaching this is a bug
     */
    public function toSnapshot(VehicleDraft $draft, Vehicle $vehicle, string $locale): array
    {
        $variants = [];
        $ord = 0;
        foreach ($draft->variants as $variant) {
            if (null === $variant->slug || '' === $variant->slug) {
                continue;
            }

            $variants[$variant->slug] = [
                'name' => $variant->name ?? $variant->slug,
                'ord' => 0 !== $variant->ord ? $variant->ord : $ord += 10,
            ];
        }
        ksort($variants);

        // The other locale's prose is carried forward untouched: this form
        // edits one language, and saving in English must not blank Ukrainian.
        $translations = [];
        foreach ($vehicle->getTranslations() as $existingLocale => $translation) {
            $translations[$existingLocale] = [
                'intro' => $translation->getIntro(),
                'body' => $translation->getBody(),
            ];
        }
        $translations[$locale] = ['intro' => $draft->intro, 'body' => $draft->body];
        ksort($translations);

        $values = [];
        foreach ($draft->values as $row) {
            if ($row->isEmpty() || null === $row->attribute) {
                continue;
            }

            $value = $this->toValue($row, $variants);
            $key = $value['attribute'].'/'.($value['variant'] ?? '-').'/'.$value['convention'];
            $values[$key] = $value;
        }
        ksort($values);

        return [
            'vehicle' => [
                'make' => $draft->make?->getSlug() ?? $vehicle->getMake()->getSlug(),
                'slug' => $vehicle->getSlug(),
                'name' => $draft->name ?? $vehicle->getName(),
                'model_year' => $draft->modelYear,
                'category' => $draft->category->value,
                'propulsion' => $draft->propulsion->value,
                'status' => $draft->status->value,
            ],
            'variants' => $variants,
            'translations' => $translations,
            'values' => $values,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $variants
     *
     * @return array<string, mixed>
     */
    private function toValue(SpecValueInput $row, array $variants): array
    {
        $attribute = $row->attribute;
        \assert(null !== $attribute);

        $variantSlug = $row->variant?->getSlug();
        if (null !== $variantSlug && !isset($variants[$variantSlug])) {
            // The variant was removed in the same submission; the value
            // becomes one the whole model year shares rather than an orphan.
            $variantSlug = null;
        }

        $raw = trim((string) $row->raw);

        $value = [
            'attribute' => $attribute->getSlug(),
            'variant' => $variantSlug,
            'convention' => $row->convention->value,
            'canonical' => null,
            'min' => null,
            'max' => null,
            'text' => null,
            'bool' => null,
            'ratio' => null,
            'original' => $raw,
            'unit_original' => null,
            'unknown' => $row->unknown,
            'note' => null === $row->note || '' === trim($row->note) ? null : trim($row->note),
            'source' => $row->source?->getId(),
        ];

        if ($row->unknown || '' === $raw) {
            $value['unknown'] = true;

            return $value;
        }

        $parsed = $this->parser->parse($raw, $attribute->getDataType());
        $value['unit_original'] = $parsed->unit;
        $value['unknown'] = $parsed->isUnknown;

        if ($parsed->isUnknown) {
            $value['note'] ??= $parsed->note;

            return $value;
        }

        $canonicalUnit = $attribute->getCanonicalUnit();
        $sourceUnit = $parsed->unit ?? $canonicalUnit;

        $convert = fn (?float $n): ?float => null === $n || '' === $canonicalUnit
            ? $n
            : $this->converter->convert($n, $sourceUnit, $canonicalUnit);

        $value['canonical'] = $convert($parsed->number);
        $value['min'] = $convert($parsed->min);
        $value['max'] = $convert($parsed->max);
        $value['text'] = $parsed->text;
        $value['bool'] = $parsed->boolean;
        $value['ratio'] = null === $parsed->numerator ? null : [$parsed->numerator, $parsed->denominator];

        if (DataType::Ratio === $attribute->getDataType()) {
            $value['canonical'] = $parsed->number;
        }

        return $value;
    }

    /** A slug from the model name and year, when the editor did not give one. */
    public function slugFor(VehicleDraft $draft): string
    {
        if (null !== $draft->slug && '' !== trim($draft->slug)) {
            return $draft->slug;
        }

        $base = trim(($draft->name ?? '').' '.($draft->modelYear ?? ''));

        return $this->slugger->slug($base)->lower()->toString();
    }
}
