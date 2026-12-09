<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Instance;
use App\Entity\TranslationContribution;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TranslationContribution> */
final class TranslationContributionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TranslationContribution::class);
    }

    /** @return list<TranslationContribution> */
    public function findPending(int $limit = 100): array
    {
        return $this->findBy(['status' => TranslationContribution::PENDING], ['createdAt' => 'ASC'], $limit);
    }

    public function countPendingFor(Instance $instance): int
    {
        return $this->count(['instance' => $instance, 'status' => TranslationContribution::PENDING]);
    }
}
