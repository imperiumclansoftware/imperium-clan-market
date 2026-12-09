<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TranslationPack;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TranslationPack> */
final class TranslationPackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TranslationPack::class);
    }

    public function findOneFor(string $domain, string $locale): ?TranslationPack
    {
        return $this->findOneBy(['domain' => $domain, 'locale' => $locale]);
    }

    /** @return list<TranslationPack> paquets non vides, filtrés par langue et/ou domaine */
    public function findPublished(string $locale = '', string $domain = ''): array
    {
        $qb = $this->createQueryBuilder('p')->where('p.version > 0')->andWhere('p.disabledAt IS NULL')->orderBy('p.domain')->addOrderBy('p.locale')->setMaxResults(500);
        if ('' !== $locale) {
            $qb->andWhere('p.locale = :locale')->setParameter('locale', $locale);
        }
        if ('' !== $domain) {
            $qb->andWhere('p.domain = :domain')->setParameter('domain', $domain);
        }

        $result = $qb->getQuery()->getResult();

        return \is_array($result) ? array_values(array_filter($result, static fn (mixed $p): bool => $p instanceof TranslationPack)) : [];
    }
}
