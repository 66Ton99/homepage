<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AttributeProposal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AttributeProposal> */
class AttributeProposalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AttributeProposal::class);
    }

    /** @return list<AttributeProposal> */
    public function findPending(int $limit = 50): array
    {
        return $this->createQueryBuilder('p')
            ->select('p', 'u', 'v')
            ->leftJoin('p.proposer', 'u')
            ->leftJoin('p.vehicle', 'v')
            ->andWhere('p.status = :pending')
            ->setParameter('pending', AttributeProposal::PENDING)
            ->orderBy('p.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countPending(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.status = :pending')
            ->setParameter('pending', AttributeProposal::PENDING)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<AttributeProposal> */
    public function findDecided(int $limit = 30): array
    {
        return $this->createQueryBuilder('p')
            ->select('p', 'u', 'd')
            ->leftJoin('p.proposer', 'u')
            ->leftJoin('p.decidedBy', 'd')
            ->andWhere('p.status != :pending')
            ->setParameter('pending', AttributeProposal::PENDING)
            ->orderBy('p.decidedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
