<?php

declare(strict_types=1);

namespace App\Security;

use App\Account\ApiKeys;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * API de publication (/api/v1/publisher/…) : authentification sans état par clé personnelle.
 * Toute requête sans clé valide reçoit un 401 JSON générique (pas de distinction clé inconnue / révoquée).
 */
final class ApiKeyAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private readonly ApiKeys $keys, private readonly EntityManagerInterface $em)
    {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        $key = str_starts_with($header, 'Bearer ') ? $this->keys->find(substr($header, 7)) : null;
        if (null === $key) {
            throw new CustomUserMessageAuthenticationException('Clé API absente, invalide, expirée ou révoquée.');
        }
        $key->markUsed();
        $this->em->flush();
        $request->attributes->set('_api_key', $key);

        return new SelfValidatingPassport(new UserBadge($key->getUser()->getUserIdentifier(), static fn () => $key->getUser()));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(['error' => 'Clé API absente, invalide, expirée ou révoquée.'], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Clé API requise (Authorization: Bearer icmk_…).'], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }
}
