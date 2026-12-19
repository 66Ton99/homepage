<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Report;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Report> */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /** @return list<Report> */
    public function findOpen(int $limit = 50): array
    {
        return $this->createQueryBuilder('r')
            ->select('r', 'rev', 'v', 'm')
            ->innerJoin('r.revision', 'rev')
            ->innerJoin('rev.vehicle', 'v')
            ->innerJoin('v.make', 'm')
            ->andWhere('r.resolvedAt IS NULL')
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countOpen(): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.resolvedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
