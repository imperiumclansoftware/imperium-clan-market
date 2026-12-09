<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Plugin;
use App\Entity\PluginRelease;
use App\Package\PluginManifest;
use App\Publishing\PackagePublisher;
use App\Repository\PluginReleaseRepository;
use App\Repository\PluginRepository;
use App\Signing\PackageSigner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

/**
 * API publique du catalogue — contrat v1 partagé avec Imperium Clan Central
 * (imperium-clan-central/docs/plugins/marketplace-api.md). Lecture seule, sans authentification.
 */
#[Route('/api/v1')]
final class CatalogController extends AbstractController
{
    private const string ID = '[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*';
    private const string VERSION = '\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?';

    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly PluginReleaseRepository $releases,
        private readonly PackagePublisher $publisher,
        private readonly PackageSigner $signer,
    ) {
    }

    /** Dépendances : objet JSON, y compris vide (`{}`, pas `[]`). */
    private const array JSON_CONTEXT = [AbstractObjectNormalizer::PRESERVE_EMPTY_OBJECTS => true];

    #[Route('/plugins', name: 'api_v1_plugins', methods: ['GET'])]
    public function list(
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter] int $limit = PluginRepository::MAX_PAGE_SIZE,
    ): JsonResponse {
        $result = $this->plugins->search($q, $page, $limit);

        return $this->json([
            'items' => array_map($this->summary(...), $result['items']),
            'page' => max(1, $page),
            'total' => $result['total'],
        ], context: self::JSON_CONTEXT);
    }

    /** Fiche d'un plugin, y compris retiré (signalé par `disabled`) ; seules les versions disponibles sont listées. */
    #[Route('/plugins/{pluginId}', name: 'api_v1_plugin', requirements: ['pluginId' => self::ID], methods: ['GET'])]
    public function show(string $pluginId): JsonResponse
    {
        $plugin = $this->plugin($pluginId);

        return $this->json([
            ...$this->summary($plugin),
            'description' => $plugin->getDescription(),
            'sourceUrl' => $plugin->getSourceUrl(),
            'updatedAt' => $plugin->getUpdatedAt()->format(\DATE_ATOM),
            'disabled' => $plugin->isDisabled(),
            'disabledReason' => $plugin->getDisabledReason(),
            'releases' => $plugin->isDisabled() ? [] : array_values(array_map(static fn (PluginRelease $r): array => [
                'version' => $r->getVersion(),
                'core' => $r->getCoreConstraint(),
                'publishedAt' => $r->getPublishedAt()->format(\DATE_ATOM),
                'changelog' => $r->getChangelog(),
                'dependencies' => (object) $r->getDependencies(),
            ], array_filter($this->releases->findForPlugin($plugin), static fn (PluginRelease $r): bool => !$r->isDisabled()))),
        ], context: self::JSON_CONTEXT);
    }

    /**
     * État de plugins installés (pour les instances) : retrait du plugin ou de certaines versions, avec le motif.
     * Identifiants inconnus ignorés ; 50 au plus.
     */
    #[Route('/status', name: 'api_v1_status', methods: ['GET'])]
    public function status(#[MapQueryParameter] string $ids = ''): JsonResponse
    {
        $items = [];
        foreach (\array_slice(array_unique(array_filter(explode(',', $ids))), 0, 50) as $id) {
            $plugin = 1 === preg_match(PluginManifest::ID_PATTERN, $id) ? $this->plugins->findOneByPluginId($id) : null;
            if (null === $plugin) {
                continue;
            }
            $disabledReleases = [];
            foreach ($this->releases->findForPlugin($plugin) as $release) {
                if ($release->isDisabled()) {
                    $disabledReleases[$release->getVersion()] = $release->getDisabledReason();
                }
            }
            $items[] = [
                'id' => $plugin->getPluginId(),
                'disabled' => $plugin->isDisabled(),
                'reason' => $plugin->getDisabledReason(),
                'disabledReleases' => (object) $disabledReleases,
                'latestVersion' => $plugin->getLatestVersion(),
            ];
        }

        return $this->json(['items' => $items], context: self::JSON_CONTEXT);
    }

    #[Route('/plugins/{pluginId}/releases/{version}', name: 'api_v1_release', requirements: ['pluginId' => self::ID, 'version' => self::VERSION], methods: ['GET'])]
    public function release(string $pluginId, string $version): JsonResponse
    {
        $release = $this->releaseOf($pluginId, $version);
        if (null !== ($gone = self::gone($release))) {
            return $gone;
        }

        return $this->json([
            'id' => $pluginId,
            'version' => $release->getVersion(),
            'core' => $release->getCoreConstraint(),
            'publishedAt' => $release->getPublishedAt()->format(\DATE_ATOM),
            'changelog' => $release->getChangelog(),
            'dependencies' => (object) $release->getDependencies(),
            'size' => $release->getSize(),
            'sha256' => $release->getSha256(),
            'keyId' => $release->getKeyId(),
            'signature' => $release->getSignature(),
            'downloadUrl' => $this->generateUrl('api_v1_download', ['pluginId' => $pluginId, 'version' => $version]),
        ], context: self::JSON_CONTEXT);
    }

    #[Route('/plugins/{pluginId}/releases/{version}/download', name: 'api_v1_download', requirements: ['pluginId' => self::ID, 'version' => self::VERSION], methods: ['GET'])]
    public function download(string $pluginId, string $version): BinaryFileResponse|JsonResponse
    {
        $release = $this->releaseOf($pluginId, $version);
        if (null !== ($gone = self::gone($release))) {
            return $gone;
        }
        $file = $this->publisher->archivePath($release);
        if (!is_file($file)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($file, headers: ['Content-Type' => 'application/zip']);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $pluginId.'-'.$version.'.zip');
        $response->setPublic();
        $response->setMaxAge(86400); // contenu immuable

        return $response;
    }

    /** Clé(s) publique(s) de signature, à approuver sur les instances (à vérifier par un autre canal). */
    #[Route('/keys', name: 'api_v1_keys', methods: ['GET'])]
    public function keys(): JsonResponse
    {
        $publicKey = $this->signer->publicKey();

        return $this->json(null === $publicKey ? new \stdClass() : [$this->signer->keyId() => $publicKey]);
    }

    /** @return array{id: string, name: string, vendor: string, summary: string, latestVersion: string, type: string, dependencies: object} */
    private function summary(Plugin $plugin): array
    {
        $latest = $this->releases->findOneFor($plugin, $plugin->getLatestVersion());

        return [
            'id' => $plugin->getPluginId(),
            'name' => $plugin->getName(),
            'vendor' => $plugin->getVendor(),
            'summary' => $plugin->getSummary(),
            'latestVersion' => $plugin->getLatestVersion(),
            'type' => $plugin->getType()->value,
            // Plugins requis par la dernière version : identifiant → contrainte.
            'dependencies' => (object) ($latest?->getDependencies() ?? []),
        ];
    }

    /** Version ou plugin retiré : 410 avec le motif (plus mis à disposition). */
    private static function gone(PluginRelease $release): ?JsonResponse
    {
        $plugin = $release->getPlugin();
        if (!$plugin->isDisabled() && !$release->isDisabled()) {
            return null;
        }

        return new JsonResponse([
            'error' => 'Retiré du market par un administrateur.',
            'reason' => $plugin->isDisabled() ? $plugin->getDisabledReason() : $release->getDisabledReason(),
        ], Response::HTTP_GONE);
    }

    private function plugin(string $pluginId): Plugin
    {
        $plugin = 1 === preg_match(PluginManifest::ID_PATTERN, $pluginId) ? $this->plugins->findOneByPluginId($pluginId) : null;

        return $plugin ?? throw $this->createNotFoundException();
    }

    private function releaseOf(string $pluginId, string $version): PluginRelease
    {
        return $this->releases->findOneFor($this->plugin($pluginId), $version) ?? throw $this->createNotFoundException();
    }
}
