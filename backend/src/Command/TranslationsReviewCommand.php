<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\TranslationContribution;
use App\Repository\TranslationContributionRepository;
use App\Translation\TranslationModeration;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

/**
 * Modération des traductions envoyées par les instances :
 *   market:translations:review                       contributions en attente
 *   market:translations:review <id>                  détail (texte source → traduction)
 *   market:translations:review <id> --accept         fusion dans le paquet diffusé (version + 1)
 *   market:translations:review <id> --reject="motif" refus, motif visible par l'instance
 */
#[AsCommand(name: 'market:translations:review', description: 'Modère les traductions envoyées par les instances.')]
final class TranslationsReviewCommand
{
    public function __construct(
        private readonly TranslationContributionRepository $contributions,
        private readonly TranslationModeration $moderation,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Identifiant de la contribution')] string $id = '',
        #[Option('Accepter et diffuser')] bool $accept = false,
        #[Option('Refuser, avec un motif')] string $reject = '',
    ): int {
        if ('' === $id) {
            $pending = $this->contributions->findPending();
            if ([] === $pending) {
                $io->success('Aucune contribution en attente.');

                return Command::SUCCESS;
            }
            $io->table(['Identifiant', 'Reçue', 'Instance', 'Domaine', 'Langue', 'Entrées'], array_map(static fn (TranslationContribution $c): array => [
                (string) $c->getId(), $c->getCreatedAt()->format('Y-m-d H:i'), $c->getInstance()->getName(), $c->getDomain(), $c->getLocale(), \count($c->getEntries()),
            ], $pending));

            return Command::SUCCESS;
        }

        $contribution = Uuid::isValid($id) ? $this->contributions->find(Uuid::fromString($id)) : null;
        if (null === $contribution) {
            $io->error('Contribution introuvable.');

            return Command::FAILURE;
        }
        if ($accept && '' !== $reject) {
            $io->error('--accept ou --reject, pas les deux.');

            return Command::INVALID;
        }
        if (($accept || '' !== $reject) && TranslationContribution::PENDING !== $contribution->getStatus()) {
            $io->error('Contribution déjà modérée ('.$contribution->getStatus().').');

            return Command::FAILURE;
        }
        if ($accept) {
            $pack = $this->moderation->accept($contribution);
            $io->success(\sprintf('Acceptée : paquet %s / %s en version %d (%d chaînes).', $pack->getDomain(), $pack->getLocale(), $pack->getVersion(), \count($pack->getEntries())));

            return Command::SUCCESS;
        }
        if ('' !== $reject) {
            $this->moderation->reject($contribution, $reject);
            $io->success('Refusée.');

            return Command::SUCCESS;
        }

        $io->title(\sprintf('%s · %s · %s · %s', $contribution->getInstance()->getName(), $contribution->getDomain(), $contribution->getLocale(), $contribution->getStatus()));
        $rows = [];
        foreach ($contribution->getEntries() as $source => $translation) {
            $rows[] = [$source, $translation];
        }
        $io->table(['Texte source (fr)', 'Traduction'], $rows);

        return Command::SUCCESS;
    }
}
