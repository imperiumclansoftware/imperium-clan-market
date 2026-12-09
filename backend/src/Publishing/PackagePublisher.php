<?php

declare(strict_types=1);

namespace App\Publishing;

use App\Entity\Plugin;
use App\Entity\PluginRelease;
use App\Entity\User;
use App\Package\InvalidPluginException;
use App\Package\PluginManifest;
use App\Package\SafeZipExtractor;
use App\Repository\PluginReleaseRepository;
use App\Repository\PluginRepository;
use App\Signing\PackageSigner;
use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Publie une archive de plugin : mêmes contrôles que les instances à l'installation (extraction défensive,
 * manifeste strict, cohérence bundle / remoteEntry), puis empreinte, signature et stockage hors de public/.
 */
final readonly class PackagePublisher
{
    public const int MAX_ARCHIVE_BYTES = 50 * 1024 * 1024;

    public function __construct(
        private SafeZipExtractor $extractor,
        private PackageSigner $signer,
        private PluginRepository $plugins,
        private PluginReleaseRepository $releases,
        private EntityManagerInterface $em,
        #[Autowire('%env(resolve:MARKET_STORAGE_DIR)%')] private string $storageDir,
    ) {
    }

    /**
     * @param User|null   $owner     éditeur (soumission) ; il devient propriétaire d'un nouveau plugin
     * @param string|null $sourceUrl dépôt des sources indiqué à la soumission
     */
    public function publish(string $archive, string $changelog = '', ?User $owner = null, ?string $sourceUrl = null): PluginRelease
    {
        $size = is_file($archive) ? (int) filesize($archive) : 0;
        if ($size < 1 || $size > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidPluginException('Archive absente ou de plus de 50 Mo.');
        }

        ['manifest' => $manifest, 'sources' => $sources] = $this->inspect($archive);
        $this->assertDependenciesPublished($manifest);
        $plugin = $this->plugins->findOneByPluginId($manifest->id);
        if (null !== $plugin && null !== $this->releases->findOneFor($plugin, $manifest->version)) {
            throw new InvalidPluginException(\sprintf('%s %s est déjà publiée : une version publiée est immuable.', $manifest->id, $manifest->version));
        }

        $sha256 = (string) hash_file('sha256', $archive);
        $signature = $this->signer->sign($manifest->id, $manifest->version, $sha256);

        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 0o750, true) && !is_dir($this->storageDir)) {
            throw new \RuntimeException('Stockage des paquets inaccessible.');
        }
        $storageFile = Uuid::v4().'.zip'; // v4 : le nom ne révèle pas la date
        if (!copy($archive, $this->storageDir.'/'.$storageFile)) {
            throw new \RuntimeException('Enregistrement de l\'archive impossible.');
        }
        chmod($this->storageDir.'/'.$storageFile, 0o640);

        if (null === $plugin) {
            $plugin = new Plugin($manifest->id);
            $plugin->describe($manifest, $manifest->version);
            $plugin->setOwner($owner);
            $this->em->persist($plugin);
        } elseif (Comparator::greaterThan($manifest->version, $plugin->getLatestVersion())) {
            $plugin->describe($manifest, $manifest->version);
        }
        if (null !== $sourceUrl) {
            $plugin->setSourceUrl($sourceUrl);
        }
        if (null !== $sources && $plugin->getLatestVersion() === $manifest->version) {
            $plugin->setTranslatableSources($sources);
        }

        $release = new PluginRelease(
            $plugin, $manifest->version, $manifest->coreConstraint, mb_substr($changelog, 0, 2000),
            $size, $sha256, $this->signer->keyId(), $signature, $storageFile,
        );
        $release->setDependencies($manifest->dependencies);
        $this->em->persist($release);
        $this->em->flush();

        return $release;
    }

    /**
     * Chaque plugin requis doit être disponible sur ce market dans une version qui satisfait la contrainte :
     * sinon aucune instance ne pourrait installer le paquet.
     */
    private function assertDependenciesPublished(PluginManifest $manifest): void
    {
        foreach ($manifest->dependencies as $id => $constraint) {
            $dependency = $this->plugins->findOneByPluginId($id);
            $available = null === $dependency || $dependency->isDisabled() ? [] : array_filter(
                $this->releases->findForPlugin($dependency),
                static fn (PluginRelease $r): bool => !$r->isDisabled() && Semver::satisfies($r->getVersion(), $constraint),
            );
            if ([] === $available) {
                throw new InvalidPluginException(\sprintf('Dépendance %s %s : aucune version disponible sur le market ne la satisfait.', $id, $constraint));
            }
        }
    }

    public function archivePath(PluginRelease $release): string
    {
        return $this->storageDir.'/'.$release->getStorageFile();
    }

    /**
     * Contrôles d'une instance sur l'archive ; renvoie le manifeste et les chaînes traduisibles (i18n/sources.json).
     *
     * @return array{manifest: PluginManifest, sources: list<string>|null}
     */
    public function inspect(string $archive): array
    {
        $dir = sys_get_temp_dir().'/market-inspect-'.bin2hex(random_bytes(8));
        try {
            $this->extractor->extract($archive, $dir);
            $manifest = PluginManifest::fromFile($dir.'/plugin.json');

            if (null !== $manifest->backendNamespace && null !== $manifest->backendBundle) {
                $class = substr($manifest->backendBundle, \strlen($manifest->backendNamespace));
                if (!is_file($dir.'/backend/src/'.$class.'.php')) {
                    throw new InvalidPluginException('Classe du bundle introuvable dans backend/src.');
                }
            }
            if (null !== $manifest->frontendRemoteEntry) {
                $file = $dir.'/frontend/'.$manifest->frontendRemoteEntry;
                try {
                    $remote = is_file($file) ? json_decode((string) file_get_contents($file), true, 32, \JSON_THROW_ON_ERROR) : null;
                } catch (\JsonException) {
                    $remote = null;
                }
                if (!\is_array($remote) || ($remote['name'] ?? null) !== $manifest->id) {
                    throw new InvalidPluginException(\sprintf('frontend.remoteEntry absent ou dont le nom n\'est pas "%s".', $manifest->id));
                }
            }

            return ['manifest' => $manifest, 'sources' => self::sources($dir.'/i18n/sources.json')];
        } finally {
            if (is_dir($dir)) {
                SafeZipExtractor::removeTree($dir);
            }
        }
    }

    /** @return list<string>|null */
    private static function sources(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($file), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidPluginException('i18n/sources.json n’est pas un JSON valide.');
        }
        $list = \is_array($data) && \is_array($data['sources'] ?? null) ? $data['sources'] : [];

        return array_values(array_filter(\array_slice($list, 0, 5000), static fn (mixed $s): bool => \is_string($s) && '' !== $s && mb_strlen($s) <= 2000));
    }
}
