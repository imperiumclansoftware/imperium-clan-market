<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\InstanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(name: 'market:instance:revoke', description: 'Révoque le jeton d’une instance (liste des instances sans argument).')]
final class InstanceRevokeCommand
{
    public function __construct(private readonly InstanceRepository $instances, private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Identifiant de l’instance')] string $id = ''): int
    {
        if ('' === $id) {
            $io->table(['Identifiant', 'Nom', 'Créée', 'Dernière utilisation', 'État'], array_map(static fn ($i): array => [
                (string) $i->getId(), $i->getName(), $i->getCreatedAt()->format('Y-m-d H:i'), $i->getLastUsedAt()?->format('Y-m-d H:i') ?? '—', $i->isRevoked() ? 'révoquée' : 'active',
            ], $this->instances->findBy([], ['createdAt' => 'ASC'])));

            return Command::SUCCESS;
        }
        $instance = Uuid::isValid($id) ? $this->instances->find(Uuid::fromString($id)) : null;
        if (null === $instance) {
            $io->error('Instance introuvable.');

            return Command::FAILURE;
        }
        $instance->revoke();
        $this->em->flush();
        $io->success(\sprintf('Jeton de « %s » révoqué.', $instance->getName()));

        return Command::SUCCESS;
    }
}
