<?php

declare(strict_types=1);

namespace App\Command;

use App\Signing\PackageSigner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Affiche la valeur ICC_PLUGIN_TRUSTED_KEYS à donner aux instances Imperium Clan Central (clé publique seulement).
 */
#[AsCommand(name: 'market:public-key', description: 'Affiche la clé publique de signature au format ICC_PLUGIN_TRUSTED_KEYS.')]
final class PublicKeyCommand extends Command
{
    public function __construct(private readonly PackageSigner $signer)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = $this->signer->publicKey();
        if (null === $key) {
            $output->writeln('<error>MARKET_SIGNING_KEY absente (bin/console market:keygen).</error>');

            return Command::FAILURE;
        }
        $output->writeln((string) json_encode([$this->signer->keyId() => $key], \JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }
}
