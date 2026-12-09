<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\TranslationContribution;
use App\Entity\TranslationPack;
use App\Repository\PluginRepository;
use App\Repository\TranslationContributionRepository;
use App\Repository\TranslationPackRepository;
use App\Translation\InstanceTokens;
use App\Translation\TranslationRules;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

/**
 * Traductions partagées (contrat v1, section « Traductions ») : lecture publique des paquets validés,
 * contributions des instances authentifiées par jeton, diffusées seulement après modération.
 */
#[Route('/api/v1/translations')]
final class TranslationController extends AbstractController
{
    private const string DOMAIN = '(?:core|[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*)';
    private const string LOCALE = '[a-z]{2,3}(?:-[A-Z]{2})?';
    private const int MAX_BODY_BYTES = 2 * 1024 * 1024;
    private const int MAX_PENDING_PER_INSTANCE = 20;

    public function __construct(
        private readonly TranslationPackRepository $packs,
        private readonly TranslationContributionRepository $contributions,
        private readonly PluginRepository $plugins,
        private readonly InstanceTokens $tokens,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'api_v1_translations', methods: ['GET'])]
    public function list(#[MapQueryParameter] string $locale = '', #[MapQueryParameter] string $domain = ''): JsonResponse
    {
        $locale = TranslationRules::isLocale($locale) ? $locale : '';
        $domain = TranslationRules::isDomain($domain) ? $domain : '';

        return $this->json(['items' => array_map(static fn (TranslationPack $p): array => [
            'domain' => $p->getDomain(),
            'locale' => $p->getLocale(),
            'version' => $p->getVersion(),
            'count' => \count($p->getEntries()),
            'updatedAt' => $p->getUpdatedAt()->format(\DATE_ATOM),
        ], $this->packs->findPublished($locale, $domain))]);
    }

    #[Route('/{domain}/{locale}', name: 'api_v1_translation_pack', requirements: ['domain' => self::DOMAIN, 'locale' => self::LOCALE], methods: ['GET'])]
    public function pack(string $domain, string $locale): JsonResponse
    {
        $pack = $this->packs->findOneFor($domain, $locale);
        if (null === $pack || 0 === $pack->getVersion()) {
            throw $this->createNotFoundException();
        }
        if ($pack->isDisabled()) {
            return $this->json(['error' => 'Traductions retirées par un administrateur du market.', 'reason' => $pack->getDisabledReason()], Response::HTTP_GONE);
        }

        return $this->json([
            'domain' => $pack->getDomain(),
            'locale' => $pack->getLocale(),
            'version' => $pack->getVersion(),
            'updatedAt' => $pack->getUpdatedAt()->format(\DATE_ATOM),
            'entries' => (object) $pack->getEntries(),
        ]);
    }

    #[Route('/contributions', name: 'api_v1_translation_contribute', methods: ['POST'])]
    public function contribute(Request $request): JsonResponse
    {
        $instance = $this->tokens->authenticate($request);
        if (null === $instance) {
            return $this->json(['error' => 'Jeton d’instance absent, inconnu ou révoqué.'], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }
        if (\strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return $this->json(['error' => 'Contribution trop volumineuse.'], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        try {
            $data = json_decode($request->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        $domain = \is_array($data) && \is_string($data['domain'] ?? null) ? $data['domain'] : '';
        $locale = \is_array($data) && \is_string($data['locale'] ?? null) ? $data['locale'] : '';
        $entries = \is_array($data) ? ($data['entries'] ?? null) : null;
        if (!TranslationRules::isDomain($domain) || !TranslationRules::isLocale($locale) || !\is_array($entries) || \count($entries) > TranslationRules::MAX_ENTRIES) {
            return $this->json(['error' => 'Contribution invalide : domaine, langue (hors fr) et au plus 5000 entrées attendus.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (TranslationRules::CORE !== $domain && null === $this->plugins->findOneByPluginId($domain)) {
            return $this->json(['error' => 'Plugin inconnu du market.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $filtered = TranslationRules::filter($entries);
        if ([] === $filtered['entries']) {
            return $this->json(['error' => 'Aucune traduction valide (paramètres {nom} à conserver, 2000 caractères au plus).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->contributions->countPendingFor($instance) >= self::MAX_PENDING_PER_INSTANCE) {
            return $this->json(['error' => 'Trop de contributions en attente de modération pour cette instance.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $contribution = new TranslationContribution($instance, $domain, $locale, $filtered['entries']);
        $this->em->persist($contribution);
        $this->em->flush();
        $this->logger->info('Contribution de traductions reçue.', ['contribution' => (string) $contribution->getId(), 'instance' => (string) $instance->getId(), 'domain' => $domain, 'locale' => $locale, 'count' => \count($filtered['entries']), 'rejected' => $filtered['rejected']]);

        return $this->json(['id' => (string) $contribution->getId(), 'status' => $contribution->getStatus(), 'accepted' => \count($filtered['entries']), 'rejected' => $filtered['rejected']], Response::HTTP_ACCEPTED);
    }

    /** État d'une contribution, pour l'instance qui l'a envoyée seulement. */
    #[Route('/contributions/{id}', name: 'api_v1_translation_contribution', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function contribution(string $id, Request $request): JsonResponse
    {
        $instance = $this->tokens->authenticate($request);
        if (null === $instance) {
            return $this->json(['error' => 'Jeton d’instance absent, inconnu ou révoqué.'], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }
        $contribution = $this->contributions->find(Uuid::fromString($id));
        if (null === $contribution || !$contribution->getInstance()->getId()->equals($instance->getId())) {
            throw $this->createNotFoundException();
        }
        $this->em->flush(); // date de dernière utilisation du jeton

        return $this->json(['id' => (string) $contribution->getId(), 'status' => $contribution->getStatus(), 'reason' => $contribution->getReason()]);
    }
}
