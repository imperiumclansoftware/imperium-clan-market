<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Premier lancement (image Docker) : crée l'administrateur initial si AUCUN compte n'existe.
 * Le mot de passe, aléatoire, n'est jamais affiché ni journalisé : il est écrit dans un fichier lisible
 * par le seul propriétaire, que l'administrateur lit une fois puis supprime.
 */
#[AsCommand(name: 'app:admin:bootstrap', description: 'Crée le premier administrateur si aucun compte n\'existe (mot de passe aléatoire écrit dans un fichier).')]
final class BootstrapAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse du premier administrateur')
            ->addArgument('credentials-file', InputArgument::REQUIRED, 'Fichier où écrire l\'adresse et le mot de passe (mode 600)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->em->getRepository(User::class)->count([]) > 0) {
            return Command::SUCCESS;
        }

        $email = $input->getArgument('email');
        $file = $input->getArgument('credentials-file');
        \assert(\is_string($email) && \is_string($file));
        $email = mb_strtolower($email);
        if (\count($this->validator->validate($email, [new Assert\NotBlank(), new Assert\Email()])) > 0) {
            $io->error(\sprintf('Adresse du premier administrateur invalide : « %s ».', $email));

            return Command::FAILURE;
        }
        $password = self::generatePassword();
        self::writeCredentials($file, $email, $password);

        $user = new User($email);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->setAdmin(true);
        $this->em->persist($user);
        $this->em->flush();
        sodium_memzero($password);

        $io->success(\sprintf('Premier administrateur %s créé. Mot de passe dans %s (à lire puis supprimer).', $email, $file));

        return Command::SUCCESS;
    }

    /** 24 caractères base64url (144 bits), avec au moins un chiffre et une majuscule et une minuscule. */
    public static function generatePassword(): string
    {
        do {
            $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        } while (!preg_match('/\d/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password));

        return $password;
    }

    private static function writeCredentials(string $file, string $email, string $password): void
    {
        $tmp = $file.'.'.bin2hex(random_bytes(4));
        $previous = umask(0o077);
        try {
            $content = "Premier administrateur\n\nAdresse : $email\nMot de passe : $password\n\n"
                ."Connectez-vous, changez ce mot de passe (Espace éditeur), puis supprimez ce fichier.\n";
            if (false === file_put_contents($tmp, $content) || !chmod($tmp, 0o600) || !rename($tmp, $file)) {
                @unlink($tmp);
                throw new \RuntimeException(\sprintf('Écriture de %s impossible.', $file));
            }
        } finally {
            umask($previous);
        }
    }
}
