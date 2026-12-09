<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Plugin;
use App\Entity\PluginRelease;
use App\Entity\TranslationPack;
use App\Entity\User;
use App\Repository\PluginReleaseRepository;
use Composer\Semver\Comparator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Retrait (et remise à disposition) par un administrateur. Un élément retiré n'est plus diffusé :
 * plugin absent du catalogue, version non téléchargeable, paquet de traductions non listé. Les instances
 * qui l'ont installé le voient signalé (GET /api/v1/status).
 */
final readonly class Availability
{
    public function __construct(
        private PluginReleaseRepository $releases,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    public function plugin(Plugin $plugin, bool $available, string $reason, User $admin): void
    {
        $available ? $plugin->enable() : $plugin->disable($reason);
        $this->em->flush();
        $this->log('plugin', $plugin->getPluginId(), $available, $admin);
    }

    public function release(PluginRelease $release, bool $available, string $reason, User $admin): void
    {
        $available ? $release->enable() : $release->disable($reason);
        $this->refreshLatest($release->getPlugin());
        $this->em->flush();
        $this->log('release', $release->getPlugin()->getPluginId().'@'.$release->getVersion(), $available, $admin);
    }

    public function pack(TranslationPack $pack, bool $available, string $reason, User $admin): void
    {
        $available ? $pack->enable() : $pack->disable($reason);
        $this->em->flush();
        $this->log('translations', $pack->getDomain().'/'.$pack->getLocale(), $available, $admin);
    }

    /** « Dernière version » = la plus récente encore disponible (inchangée si toutes sont retirées). */
    private function refreshLatest(Plugin $plugin): void
    {
        $latest = null;
        foreach ($this->releases->findForPlugin($plugin) as $release) {
            if (!$release->isDisabled() && (null === $latest || Comparator::greaterThan($release->getVersion(), $latest))) {
                $latest = $release->getVersion();
            }
        }
        if (null !== $latest) {
            $plugin->setLatestVersion($latest);
        }
    }

    private function log(string $kind, string $target, bool $available, User $admin): void
    {
        $this->logger->notice($available ? 'Élément remis à disposition.' : 'Élément retiré.', ['kind' => $kind, 'target' => $target, 'admin' => (string) $admin->getId()]);
    }
}
