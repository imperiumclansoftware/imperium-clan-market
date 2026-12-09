<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Submission;
use App\Entity\User;
use App\Repository\SubmissionRepository;
use App\Submission\SubmissionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

/**
 * Soumissions de plugins et de traductions. Chaque action a deux routes :
 * - /api/account/… : interface web (session + jeton CSRF) ;
 * - /api/v1/publisher/… : API par clé personnelle (Authorization: Bearer icmk_…), pour les IA et applications tierces.
 * Envoi multipart/form-data : champ `file` (zip, tar, tar.gz ; ou .json pour une traduction).
 */
final class SubmissionController extends AbstractController
{
    public function __construct(
        private readonly SubmissionService $service,
        private readonly SubmissionRepository $submissions,
        #[Autowire(service: 'limiter.market_submission')] private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/api/account/submissions/plugins', name: 'account_submit_plugin', methods: ['POST'])]
    #[Route('/api/v1/publisher/plugins', name: 'publisher_submit_plugin', methods: ['POST'])]
    public function plugin(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        if (null !== ($refused = $this->guard($request, $user))) {
            return $refused;
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['error' => 'Fichier « file » manquant ou envoi incomplet (50 Mo au plus).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $sourceUrl = trim((string) $request->request->get('sourceUrl', ''));
        if ('' !== $sourceUrl && !self::isSourceUrl($sourceUrl)) {
            return $this->json(['error' => 'URL des sources invalide : adresse https:// attendue (255 caractères au plus).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $submission = $this->service->submitPlugin($user, $file->getPathname(), $file->getClientOriginalName(), self::channel($request), '' !== $sourceUrl ? $sourceUrl : null, (string) $request->request->get('changelog', ''));

        return $this->json(self::output($submission), self::status($submission));
    }

    #[Route('/api/account/submissions/translations', name: 'account_submit_translations', methods: ['POST'])]
    #[Route('/api/v1/publisher/translations', name: 'publisher_submit_translations', methods: ['POST'])]
    public function translations(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        if (null !== ($refused = $this->guard($request, $user))) {
            return $refused;
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['error' => 'Fichier « file » manquant ou envoi incomplet.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $submission = $this->service->submitTranslations($user, $file->getPathname(), $file->getClientOriginalName(), self::channel($request));

        return $this->json(self::output($submission), self::status($submission));
    }

    #[Route('/api/account/submissions', name: 'account_submissions', methods: ['GET'])]
    #[Route('/api/v1/publisher/submissions', name: 'publisher_submissions', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(array_map(self::output(...), $this->submissions->findBy(['submitter' => $user], ['createdAt' => 'DESC'], 100)));
    }

    #[Route('/api/account/submissions/{id}', name: 'account_submission', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[Route('/api/v1/publisher/submissions/{id}', name: 'publisher_submission', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    public function show(string $id, #[CurrentUser] User $user): JsonResponse
    {
        $submission = $this->submissions->find(Uuid::fromString($id));
        if (null === $submission || (!$submission->getSubmitter()->getId()->equals($user->getId()) && !$user->isAdmin())) {
            throw $this->createNotFoundException();
        }

        return $this->json(self::output($submission));
    }

    #[Route('/api/v1/publisher/me', name: 'publisher_me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['id' => (string) $user->getId(), 'email' => $user->getEmail(), 'displayName' => $user->getDisplayName()]);
    }

    /** @return array<string, mixed> */
    public static function output(Submission $s): array
    {
        return [
            'id' => (string) $s->getId(),
            'kind' => $s->getKind(),
            'channel' => $s->getChannel(),
            'status' => $s->getStatus(),
            'pluginId' => $s->getPluginId(),
            'version' => $s->getVersion(),
            'locales' => (object) $s->getLocales(),
            'originalName' => $s->getOriginalName(),
            'sourceUrl' => $s->getSourceUrl(),
            'changelog' => $s->getChangelog(),
            'message' => $s->getMessage(),
            'scan' => $s->getScan(),
            'submitter' => $s->getSubmitter()->getDisplayName(),
            'createdAt' => $s->getCreatedAt()->format(\DATE_ATOM),
            'reviewedAt' => $s->getReviewedAt()?->format(\DATE_ATOM),
        ];
    }

    private function guard(Request $request, User $user): ?JsonResponse
    {
        if (!$this->limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return $this->json(['error' => 'Trop de soumissions : réessayez dans une heure.'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'multipart/form-data')) {
            return $this->json(['error' => 'Envoi multipart/form-data attendu (champ « file »).'], Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }

        return null;
    }

    private static function channel(Request $request): string
    {
        return str_starts_with($request->getPathInfo(), '/api/v1/publisher/') ? 'api' : 'web';
    }

    private static function status(Submission $submission): int
    {
        return match ($submission->getStatus()) {
            Submission::PUBLISHED => Response::HTTP_CREATED,
            Submission::PENDING_REVIEW => Response::HTTP_ACCEPTED,
            default => Response::HTTP_UNPROCESSABLE_ENTITY,
        };
    }

    public static function isSourceUrl(string $url): bool
    {
        return mb_strlen($url) <= 255 && false !== filter_var($url, \FILTER_VALIDATE_URL)
            && 'https' === parse_url($url, \PHP_URL_SCHEME) && null === parse_url($url, \PHP_URL_USER);
    }
}
