<?php

declare(strict_types=1);

namespace App\Command;

use App\Package\InvalidPluginException;
use App\Publishing\PackagePublisher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'market:publish', description: 'Valide, signe et publie une archive de plugin.')]
final class PublishCommand extends Command
{
    public function __construct(
        private readonly PackagePublisher $publisher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('archive', InputArgument::REQUIRED, 'Archive zip du plugin (voir la documentation développeurs)')
            ->addOption('changelog', null, InputOption::VALUE_REQUIRED, 'Notes de version', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $archive = $input->getArgument('archive');
        $changelog = $input->getOption('changelog');
        \assert(\is_string($archive) && \is_string($changelog));

        try {
            $release = $this->publisher->publish($archive, $changelog);
        } catch (InvalidPluginException $e) {
            $io->error('Paquet refusé : '.$e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('%s %s publiée (%d octets, sha256 %s…, clé %s).', $release->getPlugin()->getPluginId(), $release->getVersion(), $release->getSize(), substr($release->getSha256(), 0, 12), $release->getKeyId()));

        return Command::SUCCESS;
    }
}
