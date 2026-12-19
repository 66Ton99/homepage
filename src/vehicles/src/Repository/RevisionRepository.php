<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppUser;
use App\Entity\Revision;
use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Revision> */
class RevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Revision::class);
    }

    /** @return list<Revision> newest first */
    public function findHistory(Vehicle $vehicle, int $limit = 50, int $offset = 0): array
    {
        return $this->createQueryBuilder('r')
            ->select('r', 'a')
            ->leftJoin('r.author', 'a')
            ->andWhere('r.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countFor(Vehicle $vehicle): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.vehicle = :vehicle')
            ->setParameter('vehicle', $vehicle)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Every vehicle one account has touched — the first half of a mass revert.
     *
     * @return list<Vehicle>
     */
    public function findVehiclesTouchedBy(AppUser $author): array
    {
        // Through the vehicle rather than the revision: DQL cannot hydrate a
        // joined entity as a distinct root, and a mass revert wants one row
        // per vehicle however many revisions the account wrote.
        return $this->getEntityManager()->createQueryBuilder()
            ->select('v', 'm')
            ->from(Vehicle::class, 'v')
            ->innerJoin('v.make', 'm')
            ->andWhere('EXISTS (SELECT 1 FROM App\\Entity\\Revision r WHERE r.vehicle = v AND r.author = :author)')
            ->setParameter('author', $author)
            ->orderBy('v.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The newest revision of this vehicle that the account did *not* write —
     * what a mass revert restores it to.
     */
    public function findLastUnaffectedBy(Vehicle $vehicle, AppUser $author): ?Revision
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.vehicle = :vehicle')
            ->andWhere('r.author IS NULL OR r.author != :author')
            ->setParameter('vehicle', $vehicle)
            ->setParameter('author', $author)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<Revision> the wiki's recent-changes feed */
    public function findRecent(int $limit = 30): array
    {
        return $this->createQueryBuilder('r')
            ->select('r', 'a', 'v', 'm')
            ->leftJoin('r.author', 'a')
            ->innerJoin('r.vehicle', 'v')
            ->innerJoin('v.make', 'm')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
