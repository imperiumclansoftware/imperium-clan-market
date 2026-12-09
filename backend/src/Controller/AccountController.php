<?php

declare(strict_types=1);

namespace App\Controller;

use App\Account\ApiKeys;
use App\Entity\ApiKey;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Espace personnel (session) : mot de passe et clés API personnelles. */
#[Route('/api/account')]
final class AccountController extends AbstractController
{
    public function __construct(
        private readonly ApiKeys $keys,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/password', name: 'account_password', methods: ['PUT'])]
    public function password(Request $request, #[CurrentUser] User $user, UserPasswordHasherInterface $hasher, ValidatorInterface $validator): JsonResponse
    {
        $data = $request->toArray();
        $current = \is_string($data['current'] ?? null) ? $data['current'] : '';
        $new = \is_string($data['password'] ?? null) ? $data['password'] : '';
        if (!$hasher->isPasswordValid($user, $current)) {
            return $this->json(['error' => 'Mot de passe actuel incorrect.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $violations = $validator->validate($new, [new Assert\Length(min: 12, max: 4096), new Assert\PasswordStrength(), new Assert\NotCompromisedPassword(skipOnError: true)]);
        if (\count($violations) > 0) {
            return $this->json(['error' => 'Nouveau mot de passe trop faible : 12 caractères au moins, robuste et non compromis.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setPassword($hasher->hashPassword($user, $new));
        $this->em->flush();
        $this->logger->notice('Mot de passe modifié.', ['user' => (string) $user->getId()]);

        return $this->json(['ok' => true]);
    }

    #[Route('/keys', name: 'account_keys', methods: ['GET'])]
    public function keys(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(array_map(self::key(...), $this->keys->of($user)));
    }

    #[Route('/keys', name: 'account_key_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = $request->toArray();
        $name = \is_string($data['name'] ?? null) ? trim($data['name']) : '';
        $days = $data['validDays'] ?? null;
        if ('' === $name || mb_strlen($name) > 80) {
            return $this->json(['error' => 'Nom de la clé obligatoire (80 caractères au plus).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (null !== $days && (!\is_int($days) || $days < 1 || $days > 365)) {
            return $this->json(['error' => 'Durée de validité : entre 1 et 365 jours, ou illimitée.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->keys->countActive($user) >= ApiKeys::MAX_PER_USER) {
            return $this->json(['error' => 'Dix clés actives au plus : révoquez-en une.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $created = $this->keys->create($user, $name, $days);
        $this->logger->notice('Clé API créée.', ['user' => (string) $user->getId(), 'key' => (string) $created['key']->getId()]);

        // Le secret n'est renvoyé qu'ici, une seule fois.
        return $this->json([...self::key($created['key']), 'secret' => $created['secret']], Response::HTTP_CREATED);
    }

    #[Route('/keys/{id}', name: 'account_key_revoke', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    public function revoke(string $id, #[CurrentUser] User $user): JsonResponse
    {
        $key = $this->em->find(ApiKey::class, Uuid::fromString($id));
        if (null === $key || !$key->getUser()->getId()->equals($user->getId())) {
            throw $this->createNotFoundException();
        }
        $key->revoke();
        $this->em->flush();
        $this->logger->notice('Clé API révoquée.', ['user' => (string) $user->getId(), 'key' => $id]);

        return $this->json(self::key($key));
    }

    /** @return array<string, mixed> */
    private static function key(ApiKey $key): array
    {
        $now = new \DateTimeImmutable();

        return [
            'id' => (string) $key->getId(),
            'name' => $key->getName(),
            'prefix' => $key->getPrefix(),
            'createdAt' => $key->getCreatedAt()->format(\DATE_ATOM),
            'lastUsedAt' => $key->getLastUsedAt()?->format(\DATE_ATOM),
            'expiresAt' => $key->getExpiresAt()?->format(\DATE_ATOM),
            'status' => null !== $key->getRevokedAt() ? 'revoked' : ($key->isUsable($now) ? 'active' : 'expired'),
        ];
    }
}
