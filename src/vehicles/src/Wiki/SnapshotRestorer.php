<?php

declare(strict_types=1);

namespace App\Wiki;

use App\Entity\Source;
use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;
use App\Entity\VehicleTranslation;
use App\Entity\VehicleVariant;
use App\Enum\MeasurementConvention;
use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Repository\SpecAttributeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Writes a snapshot back onto a vehicle.
 *
 * The inverse of {@see VehicleSnapshot}, and the half of rollback that does
 * the work. Addressing everything by slug is what makes an exact restore
 * possible after ids have moved: a snapshot from five months ago still finds
 * its attributes.
 *
 * The slug and the manufacturer are deliberately *not* restored. A rename
 * leaves a permanent redirect behind and is a moderator action of its own;
 * silently reversing one from a content rollback would break links that the
 * rename promised to keep.
 */
final readonly class SnapshotRestorer
{
    public function __construct(
        private EntityManagerInterface $em,
        private SpecAttributeRepository $attributes,
    ) {
    }

    /** @param array<string, mixed> $snapshot */
    public function apply(Vehicle $vehicle, array $snapshot): void
    {
        /** @var array<string, mixed> $head */
        $head = $snapshot['vehicle'] ?? [];

        $vehicle
            ->setName((string) ($head['name'] ?? $vehicle->getName()))
            ->setModelYear(isset($head['model_year']) ? (int) $head['model_year'] : null)
            ->setCategory(VehicleCategory::from((string) ($head['category'] ?? $vehicle->getCategory()->value)))
            ->setPropulsion(PropulsionType::from((string) ($head['propulsion'] ?? $vehicle->getPropulsion()->value)))
            ->setStatus(VehicleStatus::from((string) ($head['status'] ?? $vehicle->getStatus()->value)));

        $variants = $this->restoreVariants($vehicle, $snapshot['variants'] ?? []);
        $this->restoreTranslations($vehicle, $snapshot['translations'] ?? []);
        $this->restoreValues($vehicle, $snapshot['values'] ?? [], $variants);
    }

    /**
     * @param array<string, array{name?: string, ord?: int}> $wanted
     *
     * @return array<string, VehicleVariant>
     */
    private function restoreVariants(Vehicle $vehicle, array $wanted): array
    {
        $current = [];
        foreach ($vehicle->getVariants() as $variant) {
            $current[$variant->getSlug()] = $variant;
        }

        foreach ($current as $slug => $variant) {
            if (!isset($wanted[$slug])) {
                $vehicle->removeVariant($variant);
                $this->em->remove($variant);
                unset($current[$slug]);
            }
        }

        foreach ($wanted as $slug => $data) {
            $variant = $current[$slug] ?? new VehicleVariant();
            $variant->setSlug($slug)
                ->setName((string) ($data['name'] ?? $slug))
                ->setOrd((int) ($data['ord'] ?? 0));
            $vehicle->addVariant($variant);
            $this->em->persist($variant);
            $current[$slug] = $variant;
        }

        return $current;
    }

    /** @param array<string, array{intro?: string|null, body?: string|null}> $wanted */
    private function restoreTranslations(Vehicle $vehicle, array $wanted): void
    {
        foreach ($vehicle->getTranslations() as $locale => $translation) {
            if (!isset($wanted[$locale])) {
                $translation->setIntro(null)->setBody(null);
            }
        }

        foreach ($wanted as $locale => $data) {
            $translation = $vehicle->getTranslation($locale) ?? new VehicleTranslation();
            $translation->setLocale($locale)
                ->setIntro($data['intro'] ?? null)
                ->setBody($data['body'] ?? null);
            $vehicle->addTranslation($translation);
            $this->em->persist($translation);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $wanted
     * @param array<string, VehicleVariant>       $variants
     */
    private function restoreValues(Vehicle $vehicle, array $wanted, array $variants): void
    {
        $current = [];
        foreach ($vehicle->getSpecValues() as $value) {
            $current[$value->key()] = $value;
        }

        foreach ($current as $key => $value) {
            if (!isset($wanted[$key])) {
                $vehicle->removeSpecValue($value);
                $this->em->remove($value);
            }
        }

        $registry = $this->attributes->indexedBySlug();

        foreach ($wanted as $key => $data) {
            $slug = (string) ($data['attribute'] ?? '');
            $attribute = $registry[$slug] ?? null;
            if (null === $attribute) {
                // The registry never loses an attribute, so this can only mean
                // a snapshot from a database this one is not a copy of.
                throw new \RuntimeException(\sprintf('Snapshot names attribute "%s", which is not in the registry.', $slug));
            }

            $value = $current[$key] ?? new VehicleSpecValue();
            $value->setAttribute($attribute)
                ->setVariant(null === ($data['variant'] ?? null) ? null : ($variants[$data['variant']] ?? null))
                ->setConvention(MeasurementConvention::from((string) ($data['convention'] ?? 'none')))
                ->setValueOriginal((string) ($data['original'] ?? ''))
                ->setUnitOriginal($data['unit_original'] ?? null)
                ->setNote($data['note'] ?? null)
                ->setUnknown((bool) ($data['unknown'] ?? false));

            if (!$value->isUnknown()) {
                $ratio = $data['ratio'] ?? null;
                $value->setValueCanonical(self::float($data['canonical'] ?? null))
                    ->setValueMin(self::float($data['min'] ?? null))
                    ->setValueMax(self::float($data['max'] ?? null))
                    ->setValueText($data['text'] ?? null)
                    ->setValueBool($data['bool'] ?? null)
                    ->setRatio(
                        \is_array($ratio) ? (int) $ratio[0] : null,
                        \is_array($ratio) ? (int) $ratio[1] : null,
                    );
            }

            $sourceId = $data['source'] ?? null;
            $value->setSource(null === $sourceId ? null : $this->em->find(Source::class, (int) $sourceId));

            $vehicle->addSpecValue($value);
            $this->em->persist($value);
        }
    }

    private static function float(mixed $value): ?float
    {
        return null === $value ? null : (float) $value;
    }
}
