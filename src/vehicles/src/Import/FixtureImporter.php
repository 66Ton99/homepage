<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Make;
use App\Entity\Revision;
use App\Entity\SpecAttribute;
use App\Entity\Source;
use App\Entity\Vehicle;
use App\Enum\DataType;
use App\Enum\MeasurementConvention;
use App\Enum\PropulsionType;
use App\Enum\SourceKind;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Repository\MakeRepository;
use App\Repository\SourceRepository;
use App\Repository\SpecAttributeRepository;
use App\Repository\VehicleRepository;
use App\Spec\Exception\ValueParseException;
use App\Spec\UnitConverter;
use App\Spec\ValueParser;
use App\Wiki\RevisionService;
use App\Wiki\SnapshotRestorer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads a vehicle from a declarative fixture file.
 *
 * The fixture holds what the source printed, verbatim. Normalising is this
 * class's job: parsing the decimal separator the source felt like using,
 * resolving the unit, converting to the attribute's canonical one, and
 * recognising a placeholder as unknown rather than as text.
 *
 * Idempotent by construction. It builds the vehicle it wants, hands it to
 * {@see SnapshotRestorer} — the same code path a rollback uses — and asks
 * {@see RevisionService} to record it. A second run on unchanged fixtures
 * produces an identical snapshot, so no revision is appended.
 */
final readonly class FixtureImporter
{
    public function __construct(
        private EntityManagerInterface $em,
        private MakeRepository $makes,
        private VehicleRepository $vehicles,
        private SourceRepository $sources,
        private SpecAttributeRepository $attributes,
        private ValueParser $parser,
        private UnitConverter $converter,
        private SnapshotRestorer $restorer,
        private RevisionService $revisions,
        private ValidatorInterface $validator,
        /**
         * Where the documents a fixture cites actually live.
         *
         * Outside the repository on purpose: `homepage` is public, and a
         * manufacturer's spec sheet is neither ours to mirror nor something
         * the site should serve. The importer only ever reads a file to hash
         * it.
         */
        private string $sourceDirectory,
    ) {
    }

    /**
     * @return array{vehicle: Vehicle, revision: Revision|null, values: int}
     *         `revision` is null when nothing changed
     *
     * @throws ImportException
     */
    public function importFile(string $path): array
    {
        if (!is_file($path)) {
            throw new ImportException(\sprintf('No fixture at "%s".', $path));
        }

        /** @var array<string, mixed> $data */
        $data = Yaml::parseFile($path);

        return $this->import($data, basename($path));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{vehicle: Vehicle, revision: Revision|null, values: int}
     */
    public function import(array $data, string $origin): array
    {
        $make = $this->resolveMake($data['make'] ?? [], $origin);
        $vehicle = $this->resolveVehicle($make, $data['vehicle'] ?? [], $origin);
        $sources = $this->resolveSources($data, $origin);

        $snapshot = $this->buildSnapshot($data, $vehicle, $sources, $origin);

        $this->restorer->apply($vehicle, $snapshot);
        $this->em->persist($vehicle);

        $revision = $this->revisions->record(
            $vehicle,
            null,
            \sprintf('Imported from %s', $origin),
        );

        return [
            'vehicle' => $vehicle,
            'revision' => $revision,
            'values' => \count($snapshot['values']),
        ];
    }

    /** @param array<string, mixed> $data */
    private function resolveMake(array $data, string $origin): Make
    {
        $slug = self::str($data, 'slug', $origin, 'make');
        $make = $this->makes->findOneBySlug($slug) ?? new Make();

        $make->setSlug($slug)
            ->setName(self::str($data, 'name', $origin, 'make'))
            ->setCountry(isset($data['country']) ? (string) $data['country'] : null);

        $this->em->persist($make);
        $this->em->flush();

        return $make;
    }

    /** @param array<string, mixed> $data */
    private function resolveVehicle(Make $make, array $data, string $origin): Vehicle
    {
        $slug = self::str($data, 'slug', $origin, 'vehicle');
        $vehicle = $this->vehicles->findByPath($make->getSlug(), $slug) ?? new Vehicle();

        $vehicle->setMake($make)->setSlug($slug);

        if (null === $vehicle->getId()) {
            // The rest of the identity arrives with the snapshot; these two
            // fields are how the vehicle is addressed and are never restored
            // from one.
            $vehicle->setName(self::str($data, 'name', $origin, 'vehicle'));
            $this->em->persist($vehicle);
            $this->em->flush();
        }

        return $vehicle;
    }

    /**
     * The sources a fixture cites, keyed by the name its values refer to.
     *
     * A vehicle's numbers rarely all come from one document. The KTM sheet
     * omits a wheelbase KTM's own site also omits; Stark's product page omits
     * a battery capacity a dated review publishes. So `source:` is the
     * fixture's default and `sources:` names the others, and a value picks one
     * by name — because a citation that names the wrong document is worse than
     * no citation at all.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, Source> keyed by name, with `default` always present
     */
    private function resolveSources(array $data, string $origin): array
    {
        /** @var array<string, mixed> $primary */
        $primary = $data['source'] ?? [];
        $sources = ['default' => $this->resolveSource($primary, $origin)];

        /** @var array<string, array<string, mixed>> $extra */
        $extra = $data['sources'] ?? [];
        foreach ($extra as $name => $definition) {
            $sources[(string) $name] = $this->resolveSource($definition, $origin);
        }

        return $sources;
    }

    /** @param array<string, mixed> $data */
    private function resolveSource(array $data, string $origin): Source
    {
        if ([] === $data) {
            throw new ImportException(\sprintf('%s: every imported value needs a source.', $origin));
        }

        $candidate = (new Source())
            ->setKind(SourceKind::from(self::str($data, 'kind', $origin, 'source')))
            ->setTitle(self::str($data, 'title', $origin, 'source'))
            ->setPublisher(self::str($data, 'publisher', $origin, 'source'))
            ->setUrl(isset($data['url']) ? (string) $data['url'] : null)
            ->setFileSha256($this->checksum($data, $origin))
            ->setRetrievedAt(new \DateTimeImmutable(self::str($data, 'retrieved_at', $origin, 'source')))
            ->setNote(isset($data['note']) ? (string) $data['note'] : null);

        // A source that cannot be re-checked is not a citation. The entity's
        // own constraints say what each kind needs; running them here is what
        // makes the importer refuse rather than write an unverifiable value.
        $violations = $this->validator->validate($candidate);
        if (\count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = $violation->getPropertyPath().': '.$violation->getMessage();
            }

            throw new ImportException(\sprintf('%s: source is not citable — %s', $origin, implode('; ', $messages)));
        }

        $existing = $this->sources->findMatching($candidate);
        if (null !== $existing) {
            return $existing;
        }

        $this->em->persist($candidate);
        $this->em->flush();

        return $candidate;
    }

    /**
     * The SHA-256 of a file source.
     *
     * A fixture may give the digest outright, or name the file and let the
     * importer hash it — which is the usual path, because the document itself
     * stays out of the public repository. Naming a file that is not there is
     * an error rather than a shrug: the checksum is what makes a later re-read
     * start from the same bytes.
     *
     * @param array<string, mixed> $data
     */
    private function checksum(array $data, string $origin): ?string
    {
        if (isset($data['file_sha256'])) {
            return (string) $data['file_sha256'];
        }

        if (!isset($data['file'])) {
            return null;
        }

        $path = rtrim($this->sourceDirectory, '/').'/'.basename((string) $data['file']);
        if (!is_file($path)) {
            throw new ImportException(\sprintf(
                '%s: source names the file "%s", which is not in %s. Put the document there so its SHA-256 can be recorded, or give file_sha256 outright.',
                $origin,
                (string) $data['file'],
                $this->sourceDirectory,
            ));
        }

        return hash_file('sha256', $path) ?: null;
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, Source> $sources
     *
     * @return array<string, mixed>
     */
    private function buildSnapshot(array $data, Vehicle $vehicle, array $sources, string $origin): array
    {
        /** @var array<string, mixed> $head */
        $head = $data['vehicle'] ?? [];

        $variants = [];
        $ord = 0;
        /** @var array<string, array<string, mixed>> $declared */
        $declared = $data['variants'] ?? [];
        foreach ($declared as $slug => $variant) {
            $variants[(string) $slug] = [
                'name' => (string) ($variant['name'] ?? $slug),
                'ord' => (int) ($variant['ord'] ?? $ord += 10),
            ];
        }

        $translations = [];
        /** @var array<string, array<string, mixed>> $prose */
        $prose = $data['translations'] ?? [];
        foreach ($prose as $locale => $text) {
            $translations[(string) $locale] = [
                'intro' => isset($text['intro']) ? (string) $text['intro'] : null,
                'body' => isset($text['body']) ? (string) $text['body'] : null,
            ];
        }

        $values = [];
        $registry = $this->attributes->indexedBySlug();
        /** @var list<array<string, mixed>> $rows */
        $rows = $data['values'] ?? [];

        foreach ($rows as $row) {
            $value = $this->buildValue($row, $registry, $variants, $sources, $origin);
            $key = $value['attribute'].'/'.($value['variant'] ?? '-').'/'.$value['convention'];

            if (isset($values[$key])) {
                throw new ImportException(\sprintf(
                    '%s: "%s" appears twice for the same variant and convention.',
                    $origin,
                    $value['attribute'],
                ));
            }

            $values[$key] = $value;
        }

        ksort($values);
        ksort($variants);
        ksort($translations);

        return [
            'vehicle' => [
                'make' => $vehicle->getMake()->getSlug(),
                'slug' => $vehicle->getSlug(),
                'name' => self::str($head, 'name', $origin, 'vehicle'),
                'model_year' => isset($head['model_year']) ? (int) $head['model_year'] : null,
                'category' => VehicleCategory::from(self::str($head, 'category', $origin, 'vehicle'))->value,
                'propulsion' => PropulsionType::from(self::str($head, 'propulsion', $origin, 'vehicle'))->value,
                'status' => VehicleStatus::from((string) ($head['status'] ?? 'published'))->value,
            ],
            'variants' => $variants,
            'translations' => $translations,
            'values' => $values,
        ];
    }

    /**
     * @param array<string, mixed>                     $row
     * @param array<string, SpecAttribute>             $registry
     * @param array<string, array<string, int|string>> $variants
     * @param array<string, Source>                    $sources
     *
     * @return array<string, mixed>
     */
    private function buildValue(array $row, array $registry, array $variants, array $sources, string $origin): array
    {
        $slug = self::str($row, 'attribute', $origin, 'value');
        $attribute = $registry[$slug] ?? throw new ImportException(\sprintf(
            '%s: "%s" is not in the attribute registry. Add it to the definition and ship a migration; the importer will not invent one.',
            $origin,
            $slug,
        ));

        $label = \sprintf('%s → %s', $origin, $slug);
        $raw = \array_key_exists('raw', $row) ? (string) $row['raw'] : throw new ImportException($label.': no value');

        $variantSlug = isset($row['variant']) ? (string) $row['variant'] : null;
        if (null !== $variantSlug && !isset($variants[$variantSlug])) {
            throw new ImportException(\sprintf('%s: names variant "%s", which the fixture does not declare.', $label, $variantSlug));
        }

        $sourceName = isset($row['source']) ? (string) $row['source'] : 'default';
        $source = $sources[$sourceName] ?? throw new ImportException(\sprintf(
            '%s: cites source "%s", which the fixture does not declare.',
            $label,
            $sourceName,
        ));

        try {
            $parsed = $this->parser->parse($raw, $attribute->getDataType(), $label);
        } catch (ValueParseException $e) {
            throw new ImportException($e->getMessage(), previous: $e);
        }

        $value = [
            'attribute' => $slug,
            'variant' => $variantSlug,
            'convention' => isset($row['convention'])
                ? MeasurementConvention::from((string) $row['convention'])->value
                : MeasurementConvention::None->value,
            'canonical' => null,
            'min' => null,
            'max' => null,
            'text' => null,
            'bool' => null,
            'ratio' => null,
            'original' => $raw,
            'unit_original' => $parsed->unit,
            'unknown' => $parsed->isUnknown,
            'note' => isset($row['note']) ? (string) $row['note'] : $parsed->note,
            'source' => $source->getId(),
        ];

        if ($parsed->isUnknown) {
            return $value;
        }

        $canonicalUnit = $attribute->getCanonicalUnit();
        // A source that prints a bare number is trusting its own column
        // heading for the unit; the registry is what that heading means here.
        $sourceUnit = $parsed->unit ?? $canonicalUnit;

        $convert = function (?float $number) use ($sourceUnit, $canonicalUnit, $label): ?float {
            if (null === $number || '' === $canonicalUnit) {
                return $number;
            }

            try {
                return $this->converter->convert($number, $sourceUnit, $canonicalUnit);
            } catch (\InvalidArgumentException $e) {
                throw new ImportException($label.': '.$e->getMessage(), previous: $e);
            }
        };

        $value['canonical'] = $convert($parsed->number);
        $value['min'] = $convert($parsed->min);
        $value['max'] = $convert($parsed->max);
        $value['text'] = $parsed->text;
        $value['bool'] = $parsed->boolean;
        $value['ratio'] = null === $parsed->numerator ? null : [$parsed->numerator, $parsed->denominator];

        if (DataType::Ratio === $attribute->getDataType()) {
            $value['canonical'] = $parsed->number;
        }

        $this->assertWithinBounds($attribute, $value, $label);

        return $value;
    }

    /**
     * A number outside the attribute's declared bounds is almost always a unit
     * that was left off — `910` read as metres rather than millimetres. Better
     * a loud failure than a seat height of nine hundred metres.
     *
     * @param array<string, mixed> $value
     */
    private function assertWithinBounds(SpecAttribute $attribute, array $value, string $label): void
    {
        $min = $attribute->getMinCanonical();
        $max = $attribute->getMaxCanonical();

        foreach (['canonical', 'min', 'max'] as $field) {
            $number = $value[$field];
            if (!\is_float($number)) {
                continue;
            }

            if ((null !== $min && $number < $min) || (null !== $max && $number > $max)) {
                throw new ImportException(\sprintf(
                    '%s: %s %s is outside the registry\'s range of %s..%s %s. Is the unit missing from the source string?',
                    $label,
                    $field,
                    $number,
                    null === $min ? '−∞' : (string) $min,
                    null === $max ? '∞' : (string) $max,
                    $attribute->getCanonicalUnit(),
                ));
            }
        }
    }

    /** @param array<string, mixed> $data */
    private static function str(array $data, string $key, string $origin, string $section): string
    {
        if (!isset($data[$key]) || '' === (string) $data[$key]) {
            throw new ImportException(\sprintf('%s: %s is missing "%s".', $origin, $section, $key));
        }

        return (string) $data[$key];
    }
}
