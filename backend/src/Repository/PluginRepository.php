<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Plugin;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Plugin> */
final class PluginRepository extends ServiceEntityRepository
{
    public const int MAX_PAGE_SIZE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Plugin::class);
    }

    public function findOneByPluginId(string $pluginId): ?Plugin
    {
        return $this->findOneBy(['pluginId' => $pluginId]);
    }

    /**
     * Recherche paginée (taille plafonnée), paramètres liés : pas d'injection SQL ni de jokers fournis par l'utilisateur.
     *
     * @return array{items: list<Plugin>, total: int}
     */
    public function search(string $query, int $page, int $limit): array
    {
        $limit = max(1, min($limit, self::MAX_PAGE_SIZE));
        $page = max(1, min($page, 1000));

        // Plugins retirés par un administrateur : absents du catalogue.
        $qb = $this->createQueryBuilder('p')->where('p.disabledAt IS NULL');
        $query = trim(mb_substr($query, 0, 100));
        if ('' !== $query) {
            $like = '%'.addcslashes(mb_strtolower($query), '%_\\').'%';
            $qb->andWhere('LOWER(p.name) LIKE :q OR LOWER(p.summary) LIKE :q OR p.pluginId LIKE :q OR LOWER(p.vendor) LIKE :q')
                ->setParameter('q', $like);
        }

        $total = (int) (clone $qb)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Plugin> $items */
        $items = $qb->orderBy('p.name', 'ASC')
            ->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }
}
