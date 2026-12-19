<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SpecAttribute;
use App\Entity\Vehicle;
use App\Entity\VehicleSpecValue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VehicleSpecValue> */
class VehicleSpecValueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VehicleSpecValue::class);
    }

    /**
     * Every value of one vehicle, in registry order, with everything the page
     * shows already joined: attribute, group, labels, variant and source.
     *
     * @return list<VehicleSpecValue>
     */
    public function findForVehicle(Vehicle $vehicle): array
    {
        return $this->createQueryBuilder('s')
            ->select('s', 'a', 'g', 't', 'var', 'src')
            ->innerJoin('s.attribute', 'a')
            ->innerJoin('a.group', 'g')
            ->leftJoin('a.translations', 't')
            ->leftJoin('s.variant', 'var')
            ->leftJoin('s.source', 'src')
            ->andWhere('s.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle)
            ->orderBy('g.ord', 'ASC')
            ->addOrderBy('a.ord', 'ASC')
            ->addOrderBy('var.ord', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The range an attribute actually spans across the wiki, for a filter's
     * bounds.
     *
     * Unknown values are excluded rather than counted as zero — a wheelbase
     * nobody published must not drag a minimum down to nothing.
     *
     * @return array{min: float, max: float}|null
     */
    public function canonicalBounds(SpecAttribute $attribute): ?array
    {
        /** @var array{min: string|float|null, max: string|float|null} $row */
        $row = $this->createQueryBuilder('s')
            ->select('MIN(s.valueCanonical) AS min', 'MAX(s.valueCanonical) AS max')
            ->innerJoin('s.vehicle', 'v')
            ->andWhere('s.attribute = :attribute')
            ->andWhere('s.isUnknown = false')
            ->andWhere('s.valueCanonical IS NOT NULL')
            ->andWhere('v.status = :published')
            ->setParameter('attribute', $attribute)
            ->setParameter('published', \App\Enum\VehicleStatus::Published->value)
            ->getQuery()
            ->getSingleResult();

        if (null === $row['min'] || null === $row['max']) {
            return null;
        }

        return ['min' => (float) $row['min'], 'max' => (float) $row['max']];
    }
}
