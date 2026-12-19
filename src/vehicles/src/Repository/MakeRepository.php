<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Make;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Make> */
class MakeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Make::class);
    }

    public function findOneBySlug(string $slug): ?Make
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Makes that have at least one published vehicle, with the count — the
     * index's left column.
     *
     * @return list<array{make: Make, vehicles: int}>
     */
    public function findWithPublishedCounts(): array
    {
        /** @var list<array{0: Make, vehicles: string|int}> $rows */
        $rows = $this->createQueryBuilder('m')
            ->select('m', 'COUNT(v.id) AS vehicles')
            ->innerJoin('m.vehicles', 'v')
            ->andWhere('v.status = :published')
            ->setParameter('published', \App\Enum\VehicleStatus::Published->value)
            ->groupBy('m.id')
            ->orderBy('m.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (array $row): array => ['make' => $row[0], 'vehicles' => (int) $row['vehicles']],
            $rows,
        );
    }
}
