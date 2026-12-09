<?php

declare(strict_types=1);

namespace App\Translation;

use App\Entity\TranslationContribution;
use App\Entity\TranslationPack;
use App\Repository\TranslationPackRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/** Modération : une contribution acceptée est fusionnée dans le paquet (domaine, langue), dont la version augmente. */
final readonly class TranslationModeration
{
    public function __construct(
        private TranslationPackRepository $packs,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    public function accept(TranslationContribution $contribution): TranslationPack
    {
        $pack = $this->packs->findOneFor($contribution->getDomain(), $contribution->getLocale());
        if (null === $pack) {
            $pack = new TranslationPack($contribution->getDomain(), $contribution->getLocale());
            $this->em->persist($pack);
        }
        $contribution->accept();
        $pack->merge(TranslationRules::filter($contribution->getEntries())['entries']);
        $this->em->flush();
        $this->logger->info('Contribution de traductions acceptée.', ['contribution' => (string) $contribution->getId(), 'domain' => $pack->getDomain(), 'locale' => $pack->getLocale(), 'version' => $pack->getVersion()]);

        return $pack;
    }

    public function reject(TranslationContribution $contribution, string $reason): void
    {
        $contribution->reject($reason);
        $this->em->flush();
        $this->logger->info('Contribution de traductions refusée.', ['contribution' => (string) $contribution->getId()]);
    }
}
