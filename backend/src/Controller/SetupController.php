<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\SetupInput;
use App\Setup\FirstAdmin;
use App\Setup\SetupException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Installation : tant qu'aucun compte n'existe, l'interface propose de créer le premier administrateur.
 * Public (aucun compte pour s'authentifier) mais protégé par le code d'installation des journaux du conteneur,
 * une limite d'essais par adresse IP et un verrou ; désactivé dès que le premier compte existe.
 */
final class SetupController extends AbstractController
{
    public function __construct(
        private readonly FirstAdmin $firstAdmin,
        #[Autowire(service: 'limiter.setup')] private readonly RateLimiterFactoryInterface $limiter,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/setup', name: 'api_setup_state', methods: ['GET'])]
    public function state(): JsonResponse
    {
        return $this->json(['pending' => $this->firstAdmin->isPending()]);
    }

    #[Route('/api/setup', name: 'api_setup', methods: ['POST'])]
    public function create(Request $request, #[MapRequestPayload] SetupInput $input): JsonResponse
    {
        if (!$this->limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            return $this->json(['error' => 'Trop d’essais : réessayez dans quelques minutes.'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        try {
            $user = $this->firstAdmin->create($input->code, $input->email, $input->displayName, $input->password);
        } catch (SetupException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }
        $this->logger->info('Premier administrateur créé depuis l’installation.', ['user' => (string) $user->getId()]);
        $this->security->login($user, 'json_login', 'main');

        return $this->json(['pending' => false], Response::HTTP_CREATED);
    }
}
