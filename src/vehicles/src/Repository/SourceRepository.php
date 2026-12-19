<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Source;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Source> */
class SourceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Source::class);
    }

    /**
     * Find a source the importer has already written, so a second run reuses
     * it instead of creating a duplicate citation for the same document.
     */
    public function findMatching(Source $candidate): ?Source
    {
        foreach ($this->findBy(['title' => $candidate->getTitle()]) as $existing) {
            if ($existing->fingerprint() === $candidate->fingerprint()) {
                return $existing;
            }
        }

        return null;
    }
}
