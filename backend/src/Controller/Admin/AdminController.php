<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Availability;
use App\Controller\SubmissionController;
use App\Entity\Plugin;
use App\Entity\PluginRelease;
use App\Entity\Submission;
use App\Entity\TranslationPack;
use App\Entity\User;
use App\Package\InvalidPluginException;
use App\Repository\PluginReleaseRepository;
use App\Repository\PluginRepository;
use App\Repository\SubmissionRepository;
use App\Repository\TranslationPackRepository;
use App\Repository\UserRepository;
use App\Submission\SubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Administration du market (ROLE_ADMIN, session) : comptes, revue des soumissions, retrait de plugins,
 * de versions ou de traductions.
 */
#[Route('/api/admin')]
#[IsGranted(User::ROLE_ADMIN)]
final class AdminController extends AbstractController
{
    private const string PLUGIN_ID = '[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*';
    private const string VERSION = '\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?';

    public function __construct(
        private readonly UserRepository $users,
        private readonly PluginRepository $plugins,
        private readonly PluginReleaseRepository $releases,
        private readonly SubmissionRepository $submissions,
        private readonly TranslationPackRepository $packs,
        private readonly SubmissionService $service,
        private readonly Availability $availability,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly LoggerInterface $logger,
    ) {
    }

    // ── Comptes ──────────────────────────────────────────────────────────────

    #[Route('/users', name: 'admin_users', methods: ['GET'])]
    public function users(): JsonResponse
    {
        return $this->json(array_map(self::user(...), $this->users->findBy([], ['email' => 'ASC'])));
    }

    #[Route('/users', name: 'admin_user_create', methods: ['POST'])]
    public function createUser(Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $data = $request->toArray();
        $email = \is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : '';
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            return $this->json(['error' => 'Adresse e-mail invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (null !== $this->users->findOneBy(['email' => $email])) {
            return $this->json(['error' => 'Un compte existe déjà avec cette adresse.'], Response::HTTP_CONFLICT);
        }
        $user = new User($email);
        $user->setDisplayName(\is_string($data['displayName'] ?? null) ? $data['displayName'] : '');
        $user->setAdmin(true === ($data['admin'] ?? false));
        $password = self::temporaryPassword();
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();
        $this->logger->notice('Compte créé.', ['user' => (string) $user->getId(), 'admin' => (string) $admin->getId()]);

        // Mot de passe provisoire renvoyé une seule fois, à transmettre à l'utilisateur (qui le change ensuite).
        return $this->json(['user' => self::user($user), 'password' => $password], Response::HTTP_CREATED);
    }

    #[Route('/users/{id}', name: 'admin_user_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    public function updateUser(string $id, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $user = $this->findUser($id);
        $data = $request->toArray();
        $enabled = \is_bool($data['enabled'] ?? null) ? $data['enabled'] : $user->isEnabled();
        $isAdmin = \is_bool($data['admin'] ?? null) ? $data['admin'] : $user->isAdmin();
        if ($user->getId()->equals($admin->getId()) && (!$enabled || !$isAdmin)) {
            return $this->json(['error' => 'Vous ne pouvez pas suspendre votre compte ni retirer votre rôle d’administrateur.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (\is_string($data['displayName'] ?? null)) {
            $user->setDisplayName($data['displayName']);
        }
        $user->setEnabled($enabled);
        $user->setAdmin($isAdmin);
        $this->em->flush();
        $this->logger->notice('Compte modifié.', ['user' => $id, 'enabled' => $enabled, 'isAdmin' => $isAdmin, 'admin' => (string) $admin->getId()]);

        return $this->json(self::user($user));
    }

    #[Route('/users/{id}/password', name: 'admin_user_password', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    public function resetPassword(string $id, #[CurrentUser] User $admin): JsonResponse
    {
        $user = $this->findUser($id);
        $password = self::temporaryPassword();
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->flush();
        $this->logger->notice('Mot de passe réinitialisé.', ['user' => $id, 'admin' => (string) $admin->getId()]);

        return $this->json(['password' => $password]);
    }

    // ── Soumissions ──────────────────────────────────────────────────────────

    #[Route('/submissions', name: 'admin_submissions', methods: ['GET'])]
    public function submissions(#[MapQueryParameter] string $status = 'pending_review'): JsonResponse
    {
        $criteria = \in_array($status, [Submission::PENDING_REVIEW, Submission::PUBLISHED, Submission::REJECTED, Submission::INVALID], true) ? ['status' => $status] : [];

        return $this->json(array_map(SubmissionController::output(...), $this->submissions->findBy($criteria, ['createdAt' => 'DESC'], 200)));
    }

    #[Route('/submissions/{id}/review', name: 'admin_submission_review', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    public function review(string $id, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $submission = $this->submissions->find(Uuid::fromString($id)) ?? throw $this->createNotFoundException();
        $data = $request->toArray();
        $approve = true === ($data['approve'] ?? false);
        $reason = \is_string($data['reason'] ?? null) ? mb_substr(trim($data['reason']), 0, 500) : '';
        if (!$approve && '' === $reason) {
            return $this->json(['error' => 'Motif du refus obligatoire (visible par l’éditeur).'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $this->service->review($submission, $admin, $approve, $reason);
        } catch (InvalidPluginException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(SubmissionController::output($submission));
    }

    // ── Plugins, versions et traductions ─────────────────────────────────────

    #[Route('/plugins', name: 'admin_plugins', methods: ['GET'])]
    public function plugins(): JsonResponse
    {
        return $this->json(array_map(fn (Plugin $p): array => [
            'id' => $p->getPluginId(),
            'name' => $p->getName(),
            'vendor' => $p->getVendor(),
            'type' => $p->getType()->value,
            'latestVersion' => $p->getLatestVersion(),
            'owner' => $p->getOwner()?->getEmail(),
            'sourceUrl' => $p->getSourceUrl(),
            'disabled' => $p->isDisabled(),
            'disabledReason' => $p->getDisabledReason(),
            'releases' => array_map(static fn (PluginRelease $r): array => [
                'version' => $r->getVersion(),
                'publishedAt' => $r->getPublishedAt()->format(\DATE_ATOM),
                'disabled' => $r->isDisabled(),
                'disabledReason' => $r->getDisabledReason(),
            ], $this->releases->findForPlugin($p)),
        ], $this->plugins->findBy([], ['pluginId' => 'ASC'])));
    }

    #[Route('/plugins/{pluginId}/availability', name: 'admin_plugin_availability', requirements: ['pluginId' => self::PLUGIN_ID], methods: ['POST'])]
    public function pluginAvailability(string $pluginId, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $plugin = $this->plugins->findOneByPluginId($pluginId) ?? throw $this->createNotFoundException();
        [$available, $reason, $error] = self::availabilityInput($request);
        if (null !== $error) {
            return $error;
        }
        $this->availability->plugin($plugin, $available, $reason, $admin);

        return $this->json(['id' => $pluginId, 'disabled' => $plugin->isDisabled(), 'disabledReason' => $plugin->getDisabledReason()]);
    }

    #[Route('/plugins/{pluginId}/releases/{version}/availability', name: 'admin_release_availability', requirements: ['pluginId' => self::PLUGIN_ID, 'version' => self::VERSION], methods: ['POST'])]
    public function releaseAvailability(string $pluginId, string $version, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $plugin = $this->plugins->findOneByPluginId($pluginId) ?? throw $this->createNotFoundException();
        $release = $this->releases->findOneFor($plugin, $version) ?? throw $this->createNotFoundException();
        [$available, $reason, $error] = self::availabilityInput($request);
        if (null !== $error) {
            return $error;
        }
        $this->availability->release($release, $available, $reason, $admin);

        return $this->json(['id' => $pluginId, 'version' => $version, 'disabled' => $release->isDisabled(), 'latestVersion' => $plugin->getLatestVersion()]);
    }

    #[Route('/plugins/{pluginId}/owner', name: 'admin_plugin_owner', requirements: ['pluginId' => self::PLUGIN_ID], methods: ['PUT'])]
    public function owner(string $pluginId, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $plugin = $this->plugins->findOneByPluginId($pluginId) ?? throw $this->createNotFoundException();
        $email = $request->toArray()['email'] ?? null;
        $owner = \is_string($email) && '' !== $email ? $this->users->findOneBy(['email' => mb_strtolower(trim($email))]) : null;
        if (\is_string($email) && '' !== $email && null === $owner) {
            return $this->json(['error' => 'Aucun compte avec cette adresse.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $plugin->setOwner($owner);
        $this->em->flush();
        $this->logger->notice('Propriétaire de plugin modifié.', ['plugin' => $pluginId, 'owner' => $owner?->getId()->toRfc4122(), 'admin' => (string) $admin->getId()]);

        return $this->json(['id' => $pluginId, 'owner' => $owner?->getEmail()]);
    }

    #[Route('/translations', name: 'admin_translations', methods: ['GET'])]
    public function translations(): JsonResponse
    {
        return $this->json(array_map(static fn (TranslationPack $p): array => [
            'domain' => $p->getDomain(),
            'locale' => $p->getLocale(),
            'version' => $p->getVersion(),
            'count' => \count($p->getEntries()),
            'updatedAt' => $p->getUpdatedAt()->format(\DATE_ATOM),
            'disabled' => $p->isDisabled(),
            'disabledReason' => $p->getDisabledReason(),
        ], $this->packs->findBy([], ['domain' => 'ASC', 'locale' => 'ASC'])));
    }

    #[Route('/translations/{domain}/{locale}/availability', name: 'admin_translation_availability', requirements: ['domain' => '(?:core|'.self::PLUGIN_ID.')', 'locale' => '[a-z]{2,3}(?:-[A-Z]{2})?'], methods: ['POST'])]
    public function translationAvailability(string $domain, string $locale, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $pack = $this->packs->findOneFor($domain, $locale) ?? throw $this->createNotFoundException();
        [$available, $reason, $error] = self::availabilityInput($request);
        if (null !== $error) {
            return $error;
        }
        $this->availability->pack($pack, $available, $reason, $admin);

        return $this->json(['domain' => $domain, 'locale' => $locale, 'disabled' => $pack->isDisabled()]);
    }

    /** @return array{0: bool, 1: string, 2: JsonResponse|null} */
    private static function availabilityInput(Request $request): array
    {
        $data = $request->toArray();
        $available = true === ($data['available'] ?? false);
        $reason = \is_string($data['reason'] ?? null) ? mb_substr(trim($data['reason']), 0, 500) : '';
        $error = !$available && '' === $reason
            ? new JsonResponse(['error' => 'Motif du retrait obligatoire (affiché aux instances).'], Response::HTTP_UNPROCESSABLE_ENTITY)
            : null;

        return [$available, $reason, $error];
    }

    private function findUser(string $id): User
    {
        return $this->users->find(Uuid::fromString($id)) ?? throw $this->createNotFoundException();
    }

    /** @return array<string, mixed> */
    private static function user(User $user): array
    {
        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'displayName' => $user->getDisplayName(),
            'admin' => $user->isAdmin(),
            'enabled' => $user->isEnabled(),
            'createdAt' => $user->getCreatedAt()->format(\DATE_ATOM),
            'lastLoginAt' => $user->getLastLoginAt()?->format(\DATE_ATOM),
        ];
    }

    /** 16 caractères aléatoires (96 bits), à changer par l'utilisateur dans son espace. */
    private static function temporaryPassword(): string
    {
        return strtr(base64_encode(random_bytes(12)), '+/', 'Kx');
    }
}
