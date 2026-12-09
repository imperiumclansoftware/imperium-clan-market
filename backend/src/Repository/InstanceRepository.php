<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Instance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Instance> */
final class InstanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Instance::class);
    }

    public function findOneByTokenHash(string $hash): ?Instance
    {
        return $this->findOneBy(['tokenHash' => $hash]);
    }
}
