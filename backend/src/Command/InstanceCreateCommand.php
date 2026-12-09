<?php

declare(strict_types=1);

namespace App\Command;

use App\Translation\InstanceTokens;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'market:instance:create', description: 'Crée le jeton d’une instance Imperium Clan Central (partage de traductions).')]
final class InstanceCreateCommand
{
    public function __construct(private readonly InstanceTokens $tokens)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Nom de l’instance (ex. clan-imperium.fr)')] string $name): int
    {
        if ('' === trim($name)) {
            $io->error('Nom obligatoire.');

            return Command::INVALID;
        }
        $created = $this->tokens->create($name);
        $io->success(\sprintf('Instance « %s » créée (%s).', $created['instance']->getName(), $created['instance']->getId()));
        $io->warning('Jeton affiché une seule fois : à placer dans ICC_MARKETPLACE_TOKEN de l’instance (coffre de secrets en production), jamais dans git ni dans un journal.');
        $io->text($created['token']);

        return Command::SUCCESS;
    }
}
