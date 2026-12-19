<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SpecAttribute;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SpecAttribute> */
class SpecAttributeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SpecAttribute::class);
    }

    public function findOneBySlug(string $slug): ?SpecAttribute
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * The whole registry, in group and display order, with translations
     * loaded — one query for a page that renders every attribute it has.
     *
     * @return list<SpecAttribute>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('a')
            ->select('a', 'g', 't')
            ->innerJoin('a.group', 'g')
            ->leftJoin('a.translations', 't')
            ->orderBy('g.ord', 'ASC')
            ->addOrderBy('a.ord', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<SpecAttribute> */
    public function findFilterable(): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.filterable = true')
            ->orderBy('a.ord', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return array<string, SpecAttribute> slug => attribute */
    public function indexedBySlug(): array
    {
        $indexed = [];
        foreach ($this->findAllOrdered() as $attribute) {
            $indexed[$attribute->getSlug()] = $attribute;
        }

        return $indexed;
    }
}
