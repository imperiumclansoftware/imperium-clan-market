<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:user:create', description: 'Crée un utilisateur (mot de passe saisi en masqué, haché en Argon2id).')]
final class CreateUserCommand extends Command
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
        $this->addArgument('email', InputArgument::REQUIRED)
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Administrateur du market (comptes, revue, retraits)')
            ->addOption('display-name', null, InputOption::VALUE_REQUIRED, 'Nom affiché', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        \assert(\is_string($email));
        $password = $io->askQuestion((new Question('Mot de passe'))->setHidden(true));
        \assert(\is_string($password));

        $violations = $this->validator->validate($password, [
            new Assert\Length(min: 12),
            new Assert\PasswordStrength(),
            new Assert\NotCompromisedPassword(skipOnError: true),
        ]);
        $violations->addAll($this->validator->validate($email, [new Assert\Email()]));
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error((string) $violation->getMessage());
            }

            return Command::FAILURE;
        }

        $user = new User(mb_strtolower($email));
        $user->setAdmin((bool) $input->getOption('admin'));
        $displayName = $input->getOption('display-name');
        $user->setDisplayName(\is_string($displayName) ? $displayName : '');
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        $io->success(\sprintf('Utilisateur %s créé.', $email));

        return Command::SUCCESS;
    }
}
