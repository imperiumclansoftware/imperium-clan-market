<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/** Date de dernière connexion (connexion interactive uniquement, pas les appels par clé API). */
#[AsEventListener(event: LoginSuccessEvent::class)]
final readonly class LoginListener
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ('main' === $event->getFirewallName() && $user instanceof User) {
            $user->markLoggedIn();
            $this->em->flush();
        }
    }
}
