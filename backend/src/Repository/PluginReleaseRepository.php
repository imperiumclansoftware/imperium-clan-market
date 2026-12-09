<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Plugin;
use App\Entity\PluginRelease;
use Composer\Semver\Comparator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PluginRelease> */
final class PluginReleaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PluginRelease::class);
    }

    public function findOneFor(Plugin $plugin, string $version): ?PluginRelease
    {
        return $this->findOneBy(['plugin' => $plugin, 'version' => $version]);
    }

    /** @return list<PluginRelease> 100 versions au plus, la plus récente (au sens semver) d'abord */
    public function findForPlugin(Plugin $plugin): array
    {
        /** @var list<PluginRelease> $releases */
        $releases = $this->findBy(['plugin' => $plugin], ['publishedAt' => 'DESC'], 100);
        usort($releases, static fn (PluginRelease $a, PluginRelease $b): int => Comparator::greaterThan($a->getVersion(), $b->getVersion()) ? -1 : (Comparator::equalTo($a->getVersion(), $b->getVersion()) ? 0 : 1));

        return $releases;
    }
}
