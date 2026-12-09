<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'market:keygen', description: 'Génère une paire de clés Ed25519 de signature des paquets.')]
final class KeygenCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pair = sodium_crypto_sign_keypair();

        $io->warning('La clé secrète ne doit JAMAIS être commitée ni journalisée. Production : bin/console secrets:set MARKET_SIGNING_KEY --env=prod');
        $io->text('MARKET_SIGNING_KEY='.base64_encode(sodium_crypto_sign_secretkey($pair)));
        $io->newLine();
        $io->text('Clé publique, à approuver dans ICC_PLUGIN_TRUSTED_KEYS des instances :');
        $io->text(base64_encode(sodium_crypto_sign_publickey($pair)));
        sodium_memzero($pair);

        return Command::SUCCESS;
    }
}
