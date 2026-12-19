<?php

declare(strict_types=1);

namespace App\Spec;

use App\Entity\SpecAttribute;
use App\Entity\SpecAttributeTranslation;
use App\Entity\SpecGroup;
use App\Enum\MeasurementConvention;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Brings the stored registry into line with
 * {@see AttributeRegistryDefinition}.
 *
 * Idempotent: running it twice changes nothing the second time. It adds and
 * updates, and never removes — an attribute that disappears from the
 * definition still has values pointing at it, and dropping it would take
 * history with it.
 */
final readonly class RegistrySynchroniser
{
    public function __construct(
        private EntityManagerInterface $em,
        private UnitRegistry $units,
    ) {
    }

    /**
     * @return array{groups: int, attributes: int, updated: int} what changed
     */
    public function synchronise(): array
    {
        $groups = $this->syncGroups();
        $added = 0;
        $updated = 0;

        $existing = [];
        foreach ($this->em->getRepository(SpecAttribute::class)->findAll() as $attribute) {
            $existing[$attribute->getSlug()] = $attribute;
        }

        foreach (AttributeRegistryDefinition::flattened() as $row) {
            $d = $row['definition'];
            $attribute = $existing[$d['slug']] ?? null;

            if (null === $attribute) {
                $attribute = new SpecAttribute();
                $attribute->setSlug($d['slug']);
                $this->em->persist($attribute);
                ++$added;
            } else {
                ++$updated;
            }

            $unit = $d['unit'] ?? '';
            if ('' !== $unit) {
                // Fail here rather than at render time: a canonical unit the
                // converter cannot resolve makes every value of the attribute
                // unreadable.
                $unit = $this->units->get($unit)->symbol;
            }

            $attribute
                ->setGroup($groups[$row['group']])
                ->setOrd($row['ord'])
                ->setDataType($d['type'])
                ->setCanonicalUnit($unit)
                ->setMetricUnit(isset($d['metric']) ? $this->units->get($d['metric'])->symbol : null)
                ->setImperialUnit(isset($d['imperial']) ? $this->units->get($d['imperial'])->symbol : null)
                ->setConvention($d['convention'] ?? MeasurementConvention::None)
                ->setComparable($d['comparable'] ?? true)
                ->setFilterable($d['filterable'] ?? false)
                ->setMinCanonical($d['min'] ?? null)
                ->setMaxCanonical($d['max'] ?? null);

            foreach (['en', 'uk'] as $locale) {
                $translation = $attribute->getTranslation($locale) ?? new SpecAttributeTranslation();
                $translation
                    ->setLocale($locale)
                    ->setLabel($d[$locale])
                    ->setUnitLabel($d[$locale.'_unit'] ?? null)
                    ->setDescription($d[$locale.'_desc'] ?? null);
                $attribute->addTranslation($translation);
                $this->em->persist($translation);
            }
        }

        $this->em->flush();

        return ['groups' => \count($groups), 'attributes' => $added, 'updated' => $updated];
    }

    /** @return array<string, SpecGroup> */
    private function syncGroups(): array
    {
        $existing = [];
        foreach ($this->em->getRepository(SpecGroup::class)->findAll() as $group) {
            $existing[$group->getSlug()] = $group;
        }

        $groups = [];
        foreach (AttributeRegistryDefinition::groups() as $slug => $ord) {
            $group = $existing[$slug] ?? new SpecGroup();
            $group->setSlug($slug)->setOrd($ord);
            $this->em->persist($group);
            $groups[$slug] = $group;
        }

        $this->em->flush();

        return $groups;
    }
}
