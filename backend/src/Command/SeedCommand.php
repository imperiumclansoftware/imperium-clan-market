<?php

declare(strict_types=1);

namespace App\Command;

use App\Package\InvalidPluginException;
use App\Publishing\PackagePublisher;
use App\Repository\PluginReleaseRepository;
use App\Repository\PluginRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Publie les plugins livrés avec le market (image Docker : seed/plugins/*.zip), signés avec la clé de CE market.
 * Idempotent : une version déjà présente, même retirée par un administrateur, n'est jamais republiée.
 */
#[AsCommand(name: 'market:seed', description: 'Publie les plugins livrés avec le market s\'ils ne le sont pas encore.')]
final class SeedCommand extends Command
{
    public function __construct(
        private readonly PackagePublisher $publisher,
        private readonly PluginRepository $plugins,
        private readonly PluginReleaseRepository $releases,
        #[Autowire('%kernel.project_dir%/seed/plugins')] private readonly string $defaultDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('dir', InputArgument::OPTIONAL, 'Dossier des archives (défaut : seed/plugins)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = $input->getArgument('dir');
        $dir = \is_string($dir) ? $dir : $this->defaultDir;
        $archives = is_dir($dir) ? (glob($dir.'/*.zip') ?: []) : [];
        sort($archives);

        // Plusieurs passes : une archive dont une dépendance n'est pas encore publiée est retentée après les autres.
        $published = 0;
        $errors = [];
        while ([] !== $archives) {
            $remaining = [];
            foreach ($archives as $archive) {
                try {
                    $manifest = $this->publisher->inspect($archive)['manifest'];
                    $plugin = $this->plugins->findOneByPluginId($manifest->id);
                    if (null !== $plugin && null !== $this->releases->findOneFor($plugin, $manifest->version)) {
                        continue;
                    }
                    $this->publisher->publish($archive, 'Livré avec le market.');
                    $io->text(\sprintf('Publié : %s %s', $manifest->id, $manifest->version));
                    ++$published;
                } catch (InvalidPluginException $e) {
                    $remaining[] = $archive;
                    $errors[$archive] = $e->getMessage();
                }
            }
            if (\count($remaining) === \count($archives)) {
                foreach ($remaining as $archive) {
                    $io->error(basename($archive).' : '.$errors[$archive]);
                }

                return Command::FAILURE;
            }
            $archives = $remaining;
        }

        $io->text(\sprintf('Plugins livrés : %d nouvelle(s) publication(s).', $published));

        return Command::SUCCESS;
    }
}
