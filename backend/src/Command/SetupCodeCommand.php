<?php

declare(strict_types=1);

namespace App\Command;

use App\Setup\FirstAdmin;
use App\Setup\SetupCode;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Démarrage du conteneur : tant qu'aucun compte n'existe, génère un nouveau code d'installation et l'affiche
 * (journaux du conteneur) ; sinon supprime l'ancien. Le code ne protège qu'un formulaire à usage unique.
 */
#[AsCommand(name: 'app:setup:code', description: 'Affiche un code d’installation pour créer le premier administrateur depuis l’interface (si aucun compte n’existe).')]
final class SetupCodeCommand extends Command
{
    public function __construct(
        private readonly FirstAdmin $firstAdmin,
        private readonly SetupCode $code,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->firstAdmin->isPending()) {
            $this->code->clear();

            return Command::SUCCESS;
        }
        // Une ligne par information, préfixée : « docker compose logs … | grep INSTALLATION » suffit à retrouver le code.
        $code = $this->code->generate();
        $output->writeln([
            'INSTALLATION : aucun compte n’existe encore. Ouvrez le market dans le navigateur pour créer le premier administrateur.',
            'INSTALLATION : code d’installation = '.$code,
            'INSTALLATION : ce code change à chaque redémarrage tant que l’installation n’est pas terminée.',
        ]);

        return Command::SUCCESS;
    }
}
