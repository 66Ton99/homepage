<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Make;
use App\Entity\Vehicle;
use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Vehicle> */
class VehicleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vehicle::class);
    }

    /**
     * Resolve a `{make}/{vehicle}` pair, including removed vehicles — the
     * caller decides between rendering, `410` and a moderator's view, because
     * "not found" and "removed" are different answers.
     */
    public function findByPath(string $makeSlug, string $vehicleSlug): ?Vehicle
    {
        return $this->createQueryBuilder('v')
            ->select('v', 'm')
            ->innerJoin('v.make', 'm')
            ->andWhere('m.slug = :make')
            ->andWhere('v.slug = :vehicle')
            ->setParameter('make', $makeSlug)
            ->setParameter('vehicle', $vehicleSlug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** A vehicle that used to answer to this slug, for the permanent redirect. */
    public function findByFormerPath(string $makeSlug, string $vehicleSlug): ?Vehicle
    {
        return $this->createQueryBuilder('v')
            ->select('v', 'm')
            ->innerJoin('v.make', 'm')
            ->innerJoin('v.slugAliases', 'a')
            ->innerJoin('a.make', 'am')
            ->andWhere('am.slug = :make')
            ->andWhere('a.slug = :vehicle')
            ->setParameter('make', $makeSlug)
            ->setParameter('vehicle', $vehicleSlug)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The index and search, filtered. Every filter is reflected in the URL by
     * the caller, so a filtered result stays linkable.
     *
     * @return list<Vehicle>
     */
    public function findPublished(
        ?Make $make = null,
        ?VehicleCategory $category = null,
        ?PropulsionType $propulsion = null,
        ?string $query = null,
        ?int $year = null,
        int $limit = 60,
        int $offset = 0,
    ): array {
        return $this->publishedQuery($make, $category, $propulsion, $query, $year)
            ->orderBy('m.name', 'ASC')
            ->addOrderBy('v.name', 'ASC')
            ->addOrderBy('v.modelYear', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function countPublished(
        ?Make $make = null,
        ?VehicleCategory $category = null,
        ?PropulsionType $propulsion = null,
        ?string $query = null,
        ?int $year = null,
    ): int {
        return (int) $this->publishedQuery($make, $category, $propulsion, $query, $year)
            ->select('COUNT(v.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function publishedQuery(
        ?Make $make,
        ?VehicleCategory $category,
        ?PropulsionType $propulsion,
        ?string $query,
        ?int $year = null,
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('v')
            ->select('v', 'm')
            ->innerJoin('v.make', 'm')
            ->andWhere('v.status = :published')
            ->setParameter('published', VehicleStatus::Published->value);

        if (null !== $make) {
            $qb->andWhere('v.make = :make')->setParameter('make', $make);
        }

        if (null !== $category) {
            $qb->andWhere('v.category = :category')->setParameter('category', $category->value);
        }

        if (null !== $propulsion) {
            $qb->andWhere('v.propulsion = :propulsion')->setParameter('propulsion', $propulsion->value);
        }

        if (null !== $year) {
            $qb->andWhere('v.modelYear = :modelYear')->setParameter('modelYear', $year);
        }

        $query = null === $query ? '' : trim($query);
        if ('' !== $query) {
            // Free text is make, model and year — the three things somebody
            // types when they are looking for a bike they can name. The year
            // is matched as a number rather than cast to text: DQL has no
            // portable CAST, and a year is either typed in full or not meant.
            $where = 'm.name LIKE :q OR v.name LIKE :q OR CONCAT(m.name, \' \', v.name) LIKE :q';

            if (ctype_digit($query)) {
                $where .= ' OR v.modelYear = :year';
                $qb->setParameter('year', (int) $query);
            }

            $qb->andWhere($where)->setParameter('q', '%'.addcslashes($query, '%_').'%');
        }

        return $qb;
    }

    /**
     * Every model year the wiki has published, newest first — the search
     * form's year list, so it never offers a year that matches nothing.
     *
     * @return list<int>
     */
    public function publishedModelYears(): array
    {
        /** @var list<array{modelYear: int|string}> $rows */
        $rows = $this->createQueryBuilder('v')
            ->select('DISTINCT v.modelYear AS modelYear')
            ->andWhere('v.status = :published')
            ->andWhere('v.modelYear IS NOT NULL')
            ->setParameter('published', VehicleStatus::Published->value)
            ->orderBy('modelYear', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): int => (int) $row['modelYear'], $rows);
    }

    /**
     * Recently edited published vehicles, for the index.
     *
     * @return list<Vehicle>
     */
    public function findRecentlyEdited(int $limit = 8): array
    {
        return $this->createQueryBuilder('v')
            ->select('v', 'm')
            ->innerJoin('v.make', 'm')
            ->andWhere('v.status = :published')
            ->setParameter('published', VehicleStatus::Published->value)
            ->orderBy('v.updatedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * The "needs data" queue: published vehicles carrying unknown values,
     * most-incomplete first. This is what {@see \App\Entity\VehicleSpecValue}'s
     * `isUnknown` column is for — a text placeholder could not be counted.
     *
     * @return list<array{vehicle: Vehicle, unknowns: int}>
     */
    public function findNeedingData(int $limit = 10): array
    {
        /** @var list<array{0: Vehicle, unknowns: string|int}> $rows */
        $rows = $this->createQueryBuilder('v')
            ->select('v', 'm', 'COUNT(s.id) AS unknowns')
            ->innerJoin('v.make', 'm')
            ->innerJoin('v.specValues', 's')
            ->andWhere('v.status = :published')
            ->andWhere('s.isUnknown = true')
            ->setParameter('published', VehicleStatus::Published->value)
            ->groupBy('v.id')
            ->orderBy('unknowns', 'DESC')
            ->addOrderBy('v.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): array => ['vehicle' => $row[0], 'unknowns' => (int) $row['unknowns']],
            $rows,
        );
    }

    /**
     * Every published vehicle, for the sitemap.
     *
     * @return list<Vehicle>
     */
    public function findAllPublished(): array
    {
        return $this->createQueryBuilder('v')
            ->select('v', 'm')
            ->innerJoin('v.make', 'm')
            ->andWhere('v.status = :published')
            ->setParameter('published', VehicleStatus::Published->value)
            ->orderBy('m.slug', 'ASC')
            ->addOrderBy('v.slug', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
